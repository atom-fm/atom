<?php

declare(strict_types=1);

namespace Atom\Di;

use Atom\Di\Exception\ScopedDependencyException;
use LogicException;
use WeakMap;

final class InjectionContext
{
    /** @var array<string, mixed> */
    private array $instances = [];
    /** @var WeakMap<Injector, array<string, array{revision: int, instance: mixed}>> */
    private WeakMap $scopedInstances;
    /** @var string[] */
    private array $resolving = [];
    /** @var array<string, Injector|true> */
    private array $resolvingSingletons = [];

    private bool $disposed = false;
    private ?DisposalStack $disposables = null;

    public function __construct(private readonly ?Injector $fallbackOwner = null)
    {
        $this->scopedInstances = new WeakMap();
    }

    public function dispose(): void
    {
        if ($this->disposed) {
            return;
        }
        if ($this->resolving !== []) {
            throw new LogicException("Cannot dispose a context during resolution.");
        }
        $this->disposed = true;
        try {
            $this->disposables?->dispose();
        } finally {
            $this->instances = [];
            $this->scopedInstances = new WeakMap();
        }
    }

    /** @internal */
    public function assertActive(): void
    {
        if ($this->disposed) {
            throw new LogicException("The injection context has been disposed.");
        }
    }

    /** @internal Transients constructed for a singleton share its owner. */
    public function track(Disposable $service): void
    {
        $this->assertActive();
        $token = $this->resolvingSingleton();
        $owner = $token === null ? $this->fallbackOwner : $this->resolvingSingletons[$token];
        if ($owner instanceof Injector) {
            $owner->track($service);
        } else {
            ($this->disposables ??= new DisposalStack())->add($service);
        }
    }

    /**
     * @internal
     * @return array{revision: int, instance: mixed}|null
     */
    public function scoped(Injector $owner, string $token): ?array
    {
        return $this->scopedInstances[$owner][$token] ?? null;
    }

    /** @internal */
    public function setScoped(Injector $owner, string $token, int $revision, mixed $instance): void
    {
        $this->assertActive();
        $instances = $this->scopedInstances[$owner] ?? [];
        $instances[$token] = ["revision" => $revision, "instance" => $instance];
        $this->scopedInstances[$owner] = $instances;
    }

    public function has(string $token): bool
    {
        return array_key_exists($token, $this->instances);
    }

    public function get(string $token): mixed
    {
        $this->assertActive();
        if ($this->has($token)) {
            $this->assertCanResolveScoped($token);
        }
        return $this->instances[$token] ?? null;
    }

    /** @internal */
    public function resolvingSingleton(): ?string
    {
        $token = array_key_last($this->resolvingSingletons);
        return $token === null ? null : (string) $token;
    }

    /** @internal */
    public function assertCanResolveScoped(string $token): void
    {
        $singleton = $this->resolvingSingleton();
        if ($singleton !== null) {
            throw new ScopedDependencyException(
                "Singleton '{$singleton}' cannot resolve scoped service '{$token}'.",
                resolutionPath: $this->resolvingPath($token)
            );
        }
    }

    public function set(string $token, mixed $instance): void
    {
        $this->assertActive();
        $this->instances[$token] = $instance;
    }

    public function isResolving(string $token): bool
    {
        return in_array($token, $this->resolving, true);
    }

    public function enter(string $token, bool $singleton = false, ?Injector $owner = null): void
    {
        $this->assertActive();
        $this->resolving[] = $token;
        if ($singleton) {
            $this->resolvingSingletons[$token] = $owner ?? true;
        }
    }

    public function leave(string $token): void
    {
        for ($i = count($this->resolving) - 1; $i >= 0; $i--) {
            if ($this->resolving[$i] === $token) {
                array_splice($this->resolving, $i, 1);
                unset($this->resolvingSingletons[$token]);
                return;
            }
        }
    }

    /**
     * @return list<string>
     */
    public function resolvingPath(?string $token = null): array
    {
        return $token === null ? $this->resolving : [...$this->resolving, $token];
    }
}
