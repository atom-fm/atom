<?php

declare(strict_types=1);

namespace Atom\Di;

use Atom\Di\Attributes\Inject;
use Atom\Di\Exception\CircularDependencyException;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\Exception\ScopedDependencyException;
use Atom\Di\Exception\UnrecoverableDependencyException;
use Closure;
use Fiber;
use LogicException;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use WeakMap;

final class Injector
{
    private ?InjectionContext $activeContext = null;
    /** @var WeakMap<Fiber, InjectionContext>|null */
    private ?WeakMap $fiberContexts = null;

    private bool $disposed = false;
    private ?DisposalStack $disposables = null;
    /** @var WeakMap<Disposable, true>|null Shared identity check for factories and aliases in this injector tree. */
    private ?WeakMap $claimed = null;

    /** @var array<string, Provider> */
    private array $providers = [];
    /** @var array<string, array{revision: int, instance: mixed}> */
    private array $singletons = [];
    /** @var TypeFactory[] */
    private array $typeFactories = [];
    private ?Bindings $bindings = null;

    /** @var array<string, array{ReflectionClass, ?ReflectionMethod, list<array{ReflectionParameter, string, ?string, bool}>}> */
    private array $constructorPlans = [];

    /**
     * @param iterable<Provider>|Bindings $providers
     */
    public function __construct(iterable|Bindings $providers = [], private ?self $parent = null)
    {
        if ($providers instanceof Bindings) {
            $this->bindings = $providers;
            return;
        }

        foreach ($providers as $provider) {
            $this->providers[$provider->token] = $provider;
        }
    }

    /**
     * @param iterable<Provider>|Bindings $providers
     */
    public static function create(iterable|Bindings $providers = []): self
    {
        return new self($providers);
    }

    /**
     * @param iterable<Provider>|Bindings $providers
     */
    public function createChild(iterable|Bindings $providers = []): self
    {
        $this->assertActive();
        return new self($providers, $this);
    }

    public function dispose(): void
    {
        if ($this->disposed) {
            return;
        }
        $this->disposed = true;
        try {
            $this->disposables?->dispose();
        } finally {
            $this->singletons = [];
            $this->providers = [];
            $this->bindings = null;
            $this->constructorPlans = [];
            $this->typeFactories = [];
        }
    }

    private function assertActive(): void
    {
        if ($this->disposed) {
            throw new LogicException("The injector has been disposed.");
        }
        $this->parent?->assertActive();
    }

    /** @internal */
    public function track(Disposable $service): void
    {
        $this->assertActive();
        ($this->disposables ??= new DisposalStack())->add($service);
    }

    private function remember(Disposable $service, InjectionContext|self|null $owner): void
    {
        if ($this->parent !== null) {
            $this->parent->remember($service, $owner);
            return;
        }
        $this->claimed ??= new WeakMap();
        if (!isset($this->claimed[$service])) {
            $this->claimed[$service] = true;
            $owner?->track($service);
        }
    }

    public function has(string $token): bool
    {
        return $this->localProvider($token) !== null ||
            $this->parent?->has($token) === true ||
            class_exists($token);
    }

    public function get(string $token, ?InjectionContext $context = null): mixed
    {
        return $this->resolve($token, $context ?? $this->implicitContext());
    }

    /**
     * Wrap a local registration without resolving it. Install the returned provider
     * in the same bindings to retain its lifetime and any existing singleton.
     */
    public function decoratedProvider(string $token, Closure $decorate): Provider
    {
        $this->assertActive();
        $provider = $this->localProvider($token)
            ?? throw new DependencyResolutionException("No local provider found for token '{$token}'.");
        $cached = $this->singletons[$token] ?? null;
        if ($cached !== null && $cached["revision"] === ($this->bindings?->revision($token) ?? 0)) {
            return $this->decorateValue($token, $cached["instance"], $decorate);
        }
        if ($provider->kind === ProviderKind::Value && $provider->lifetime === ProviderLifetime::Singleton) {
            return $this->decorateValue($token, $provider->value, $decorate);
        }
        return Provider::factory(
            $token,
            static fn(self $injector, InjectionContext $context) => $decorate($injector->resolveProvider($provider, $context)),
            $provider->lifetime
        );
    }

    private function decorateValue(string $token, mixed $original, Closure $decorate): Provider
    {
        $instance = $decorate($original);
        if ($instance instanceof Disposable && $instance !== $original) {
            $this->remember($instance, $this);
        }
        return Provider::value($token, $instance);
    }

    /** Resolve explicit services and type factories without falling back to autowiring. */
    public function getIfProvided(string $token, ?InjectionContext $context = null): mixed
    {
        return $this->resolve($token, $context ?? $this->implicitContext(), optional: true, autowire: false);
    }

    private function resolve(
        string $token,
        InjectionContext $context,
        bool $optional = false,
        bool $autowire = true
    ): mixed {
        $this->assertActive();
        $context->assertActive();
        if ($context->has($token)) {
            $value = $context->get($token);
            if ($value instanceof Disposable) {
                $this->remember($value, null);
            }
            return $value;
        }

        $owner = $this->findProviderOwner($token) ?? $this;
        $revision = $owner->bindings?->revision($token) ?? 0;
        $cached = $owner->singletons[$token] ?? null;
        if ($cached !== null && $cached["revision"] === $revision) {
            return $cached["instance"];
        }
        unset($owner->singletons[$token]);

        $provider = $owner->localProvider($token);

        if ($provider === null) {
            if (!class_exists($token)) {
                if ($optional) {
                    return null;
                }

                throw new DependencyResolutionException(
                    "No provider found for token '{$token}'.",
                    resolutionPath: [$token]
                );
            }

            $typeFactory = $this->findTypeFactory($token);
            if ($typeFactory !== null) {
                return $this->resolveToken($token, $context, fn() => $this->createFromFactory(
                    $context, fn() => $typeFactory->create($token, $this, $context)
                ));
            }

            if (!$autowire || ($optional && !(new ReflectionClass($token))->isInstantiable())) {
                return null;
            }

            $provider = Provider::type($token);
        }

        if ($provider->lifetime === ProviderLifetime::Scoped) {
            $context->assertCanResolveScoped($token);
            $scoped = $context->scoped($owner, $token);
            if ($scoped !== null && $scoped["revision"] === $revision) {
                return $scoped["instance"];
            }
        }

        $instance = $this->resolveToken(
            $provider->token,
            $context,
            fn(): mixed => $owner->resolveProvider($provider, $context),
            $provider->lifetime === ProviderLifetime::Singleton ? $owner : null
        );

        if ($provider->lifetime === ProviderLifetime::Singleton && $revision === ($owner->bindings?->revision($token) ?? 0)) {
            $owner->singletons[$token] = ["revision" => $revision, "instance" => $instance];
        }

        if ($provider->lifetime === ProviderLifetime::Scoped && $revision === ($owner->bindings?->revision($token) ?? 0)) {
            $context->setScoped($owner, $token, $revision, $instance);
        }

        return $instance;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function instantiate(string $className, array $parameters = [], ?InjectionContext $context = null): object
    {
        $this->assertActive();
        $context ??= $this->implicitContext();
        $context->assertActive();
        [$reflection, $constructor, $plan] = $this->constructorPlans[$className] ??= $this->constructorPlan($className);
        $arguments = $constructor === null ? [] : $this->resolveParameters($constructor, $parameters, $context, $plan);

        $instance = $reflection->newInstanceArgs($arguments);
        if ($instance instanceof Disposable) {
            $this->remember($instance, $context);
        }
        return $instance;
    }

    /** @return array{ReflectionClass, ?ReflectionMethod, list<array{ReflectionParameter, string, ?string, bool}>} */
    private function constructorPlan(string $className): array
    {
        $reflection = new ReflectionClass($className);

        if (!$reflection->isInstantiable()) {
            throw new DependencyResolutionException(
                "Class '{$className}' is not instantiable.",
                resolutionPath: [$className]
            );
        }

        $constructor = $reflection->getConstructor();
        $plan = [];
        foreach ($constructor?->getParameters() ?? [] as $parameter) {
            // Cache type metadata only. Evaluate overrides, attributes and defaults at resolution time.
            $type = $parameter->getType();
            $typed = $type instanceof ReflectionNamedType && !$type->isBuiltin()
                && $parameter->getAttributes(Inject::class) === [];
            $plan[] = [$parameter, $parameter->getName(), $typed ? $type->getName() : null, $typed && $type->allowsNull()];
        }

        return [$reflection, $constructor, $plan];
    }

    public function addTypeFactory(TypeFactory $typeFactory): self
    {
        $this->typeFactories[] = $typeFactory;
        return $this;
    }

    /**
     * @param callable|array{0: object|string, 1: string} $callback
     * @param array<string, mixed> $parameters
     */
    public function invoke(callable|array $callback, array $parameters = [], ?InjectionContext $context = null): mixed
    {
        if (is_object($callback) && !$callback instanceof Closure) {
            $callback = [$callback, "__invoke"];
        }

        $this->assertActive();
        $context ??= $this->implicitContext();
        $context->assertActive();
        $reflection = $this->reflectCallable($callback);
        $arguments = $this->resolveParameters($reflection, $parameters, $context);

        if ($reflection instanceof ReflectionMethod) {
            $target = is_array($callback) ? $callback[0] : null;
            return $reflection->invokeArgs(is_object($target) ? $target : null, $arguments);
        }

        return $reflection->invokeArgs($arguments);
    }

    private function resolveProvider(Provider $provider, InjectionContext $context): mixed
    {
        if ($provider->kind === ProviderKind::Type) {
            return $this->instantiate($provider->value, context: $context);
        }
        if ($provider->kind === ProviderKind::Existing) {
            return $this->get($provider->value, $context);
        }
        if ($provider->kind === ProviderKind::Value) {
            if ($provider->value instanceof Disposable) {
                $this->remember($provider->value, null);
            }
            return $provider->value;
        }
        return $this->createFromFactory($context, fn() => ($provider->value)($this, $context));
    }

    private function createFromFactory(InjectionContext $context, Closure $create): mixed
    {
        $instance = $this->withContext($context, $create);
        if ($instance instanceof Disposable) {
            $this->remember($instance, $context);
        }
        return $instance;
    }

    /** Use the supplied scope for implicit lookups within the callback, including nested factories. */
    public function withContext(InjectionContext $context, Closure $callback): mixed
    {
        $this->assertActive();
        $context->assertActive();
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            $previous = $this->activeContext;
            $this->activeContext = $context;
            try {
                return $callback();
            } finally {
                $this->activeContext = $previous;
            }
        }

        $contexts = $this->fiberContexts ??= new WeakMap();
        $previous = $contexts[$fiber] ?? null;
        $contexts[$fiber] = $context;
        try {
            return $callback();
        } finally {
            if ($previous === null) {
                unset($contexts[$fiber]);
            } else {
                $contexts[$fiber] = $previous;
            }
        }
    }

    private function implicitContext(): InjectionContext
    {
        $fiber = Fiber::getCurrent();
        for ($owner = $this; $owner !== null; $owner = $owner->parent) {
            $context = $fiber === null ? $owner->activeContext : ($owner->fiberContexts[$fiber] ?? null);
            if ($context !== null) {
                return $context;
            }
        }
        // A standalone lookup gets fresh scoped instances, owned by the calling injector.
        return new InjectionContext($this);
    }

    private function resolveToken(string $token, InjectionContext $context, callable $resolve, ?self $singletonOwner = null): mixed
    {
        if ($context->isResolving($token)) {
            throw new CircularDependencyException(
                "Circular dependency detected.",
                resolutionPath: $context->resolvingPath($token)
            );
        }

        $context->enter($token, $singletonOwner !== null, $singletonOwner);

        try {
            return $resolve();
        } catch (CircularDependencyException|ScopedDependencyException|UnrecoverableDependencyException $exception) {
            throw $exception;
        } catch (DependencyResolutionException $exception) {
            // Constructor parameters already record their owner. Aliases and factories do not.
            if (($exception->resolutionPath[0] ?? null) === $token) {
                throw $exception;
            }
            throw new DependencyResolutionException(
                $exception->reason, $exception, [$token, ...$exception->resolutionPath]
            );
        } catch (\Throwable $exception) {
            throw new DependencyResolutionException(
                "Failed to resolve token '{$token}': {$exception->getMessage()}",
                $exception,
                [$token]
            );
        } finally {
            $context->leave($token);
        }
    }

    private function localProvider(string $token): ?Provider
    {
        return $this->bindings?->providers()[$token] ?? $this->providers[$token] ?? null;
    }

    private function findProviderOwner(string $token): ?self
    {
        if ($this->localProvider($token) !== null) {
            return $this;
        }

        return $this->parent?->findProviderOwner($token);
    }

    private function findTypeFactory(string $className): ?TypeFactory
    {
        $typeFactories = [...($this->bindings?->typeFactories() ?? []), ...$this->typeFactories];

        if ($typeFactories === []) {
            return $this->parent?->findTypeFactory($className);
        }
        $type = new TypeInfo($className);
        foreach ($typeFactories as $typeFactory) {
            if ($typeFactory->matches($type)) {
                return $typeFactory;
            }
        }

        return $this->parent?->findTypeFactory($className);
    }

    /**
     * @param array<string, mixed> $parameters
     * @param list<array{ReflectionParameter, string, ?string, bool}>|null $plan
     * @return array<int, mixed>
     */
    private function resolveParameters(
        ReflectionFunctionAbstract $function,
        array $parameters,
        InjectionContext $context,
        ?array $plan = null
    ): array {
        $arguments = [];

        foreach ($plan ?? $function->getParameters() as $entry) {
            if ($entry instanceof ReflectionParameter) {
                $parameter = $entry;
                $token = null;
            } else {
                [$parameter, $name, $token, $optional] = $entry;
            }
            try {
                if ($token !== null && !array_key_exists($name, $parameters)) {
                    $arguments[] = $this->resolve($token, $context, optional: $optional);
                } else {
                    $arguments[] = $this->resolveParameter($parameter, $parameters, $context);
                }
            } catch (UnrecoverableDependencyException $exception) {
                throw $exception;
            } catch (DependencyResolutionException $exception) {
                throw $this->parameterFailure($function, $parameter, $exception, $context);
            }
        }

        return $arguments;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function resolveParameter(ReflectionParameter $parameter, array $parameters, InjectionContext $context): mixed
    {
        if (array_key_exists($parameter->getName(), $parameters)) {
            return $parameters[$parameter->getName()];
        }

        $inject = $parameter->getAttributes(Inject::class)[0] ?? null;
        if ($inject !== null) {
            return $this->get($inject->newInstance()->token, $context);
        }

        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            return $this->resolve($type->getName(), $context, optional: $type->allowsNull());
        }

        if ($parameter->isDefaultValueAvailable()) {
            return $parameter->getDefaultValue();
        }

        throw new DependencyResolutionException(
            "Unable to resolve parameter '{$parameter->getName()}'.",
            resolutionPath: ['$' . $parameter->getName()]
        );
    }

    private function reflectCallable(callable|array $callback): ReflectionFunction|ReflectionMethod
    {
        if (is_array($callback)) {
            return new ReflectionMethod($callback[0], $callback[1]);
        }

        if ($callback instanceof Closure) {
            return new ReflectionFunction($callback);
        }

        if (is_string($callback) && str_contains($callback, "::")) {
            return ReflectionMethod::createFromMethodName($callback);
        }

        return new ReflectionFunction($callback);
    }

    private function parameterFailure(
        ReflectionFunctionAbstract $function,
        ReflectionParameter $parameter,
        DependencyResolutionException $exception,
        InjectionContext $context
    ): DependencyResolutionException {
        $owner = $step = $function->getName();
        if ($function instanceof ReflectionMethod) {
            $class = $function->getDeclaringClass()->getName();
            $owner = $class . "::" . $function->getName();
            $step = $function->isConstructor() ? $class : $owner;
        }
        $path = [$step, ...$exception->resolutionPath];
        if ($exception instanceof CircularDependencyException || $exception instanceof ScopedDependencyException) {
            // These failures already captured all active tokens, except a directly invoked caller.
            return $context->resolvingPath() !== [] ? $exception
                : new $exception($exception->reason, $exception, $path);
        }
        return new DependencyResolutionException(
            "Unable to resolve parameter '{$parameter->getName()}' for {$owner}: {$exception->reason}",
            $exception,
            $path
        );
    }
}
