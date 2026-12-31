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
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use WeakMap;

final class Injector
{
    private static ?InjectionContext $factoryContext = null;
    /** @var WeakMap<Fiber, InjectionContext>|null */
    private static ?WeakMap $fiberFactoryContexts = null;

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
        return new self($providers, $this);
    }

    public function has(string $token): bool
    {
        return $this->localProvider($token) !== null ||
            $this->parent?->has($token) === true ||
            class_exists($token);
    }

    public function get(string $token, ?InjectionContext $context = null): mixed
    {
        return $this->resolve($token, $context ?? self::implicitContext());
    }

    /**
     * Wrap a local registration without resolving it. Install the returned provider
     * in the same bindings to retain its lifetime and any existing singleton.
     */
    public function decoratedProvider(string $token, Closure $decorate): Provider
    {
        $provider = $this->localProvider($token)
            ?? throw new DependencyResolutionException("No local provider found for token '{$token}'.");
        $cached = $this->singletons[$token] ?? null;
        if ($cached !== null && $cached["revision"] === ($this->bindings?->revision($token) ?? 0)) {
            return Provider::value($token, $decorate($cached["instance"]));
        }
        if ($provider->kind === ProviderKind::Value && $provider->lifetime === ProviderLifetime::Singleton) {
            return Provider::value($token, $decorate($provider->value));
        }
        return Provider::factory(
            $token,
            static fn(self $injector, InjectionContext $context) => $decorate($injector->resolveProvider($provider, $context)),
            $provider->lifetime
        );
    }

    /** Resolve explicit services and type factories without falling back to autowiring. */
    public function getIfProvided(string $token, ?InjectionContext $context = null): mixed
    {
        return $this->resolve($token, $context ?? self::implicitContext(), optional: true, autowire: false);
    }

    private function resolve(
        string $token,
        InjectionContext $context,
        bool $optional = false,
        bool $autowire = true
    ): mixed {
        if ($context->has($token)) {
            return $context->get($token);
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
                return $this->resolveToken($token, $context, fn(): mixed => $typeFactory->create($token, $this, $context));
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
            $provider->lifetime === ProviderLifetime::Singleton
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
        $context ??= self::implicitContext();
        [$reflection, $constructor, $plan] = $this->constructorPlans[$className] ??= $this->constructorPlan($className);
        $arguments = $constructor === null ? [] : $this->resolveParameters($constructor, $parameters, $context, $plan);

        return $reflection->newInstanceArgs($arguments);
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

        $context ??= self::implicitContext();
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
        return match ($provider->kind) {
            ProviderKind::Type => $this->instantiate($provider->value, context: $context),
            ProviderKind::Value => $provider->value,
            ProviderKind::Factory => $this->resolveFactory($provider->value, $context),
            ProviderKind::Existing => $this->get($provider->value, $context),
        };
    }

    private function resolveFactory(callable $factory, InjectionContext $context): mixed
    {
        if ($context->resolvingSingleton() === null) {
            return $factory($this, $context);
        }

        // Factories can call the injector without explicitly forwarding their context.
        $fiber = Fiber::getCurrent();
        if ($fiber === null) {
            $previous = self::$factoryContext;
            self::$factoryContext = $context;
            try {
                return $factory($this, $context);
            } finally {
                self::$factoryContext = $previous;
            }
        }

        $contexts = self::$fiberFactoryContexts ??= new WeakMap();
        $previous = $contexts[$fiber] ?? null;
        $contexts[$fiber] = $context;
        try {
            return $factory($this, $context);
        } finally {
            if ($previous === null) {
                unset($contexts[$fiber]);
            } else {
                $contexts[$fiber] = $previous;
            }
        }
    }

    private static function implicitContext(): InjectionContext
    {
        $fiber = Fiber::getCurrent();
        $context = $fiber === null ? self::$factoryContext : (self::$fiberFactoryContexts[$fiber] ?? null);
        return $context ?? new InjectionContext();
    }

    private function resolveToken(string $token, InjectionContext $context, callable $resolve, bool $singleton = false): mixed
    {
        if ($context->isResolving($token)) {
            throw new CircularDependencyException(
                "Circular dependency detected.",
                resolutionPath: $context->resolvingPath($token)
            );
        }

        $context->enter($token, $singleton);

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
