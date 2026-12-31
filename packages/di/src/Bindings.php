<?php

declare(strict_types=1);

namespace Atom\Di;

use ArrayIterator;
use IteratorAggregate;
use Traversable;

/**
 * @implements IteratorAggregate<string, Provider>
 */
final class Bindings implements IteratorAggregate
{
    /** @var array<string, Provider> */
    private array $providers = [];
    /** @var array<string, int> */
    private array $revisions = [];
    /** @var TypeFactory[] */
    private array $typeFactories = [];

    public static function create(): self
    {
        return new self();
    }

    public function bind(string $token): BindingBuilder
    {
        return new BindingBuilder($this, $token);
    }

    public function has(string $token): bool
    {
        return isset($this->providers[$token]);
    }

    public function type(string $token, ?string $className = null): BindingRegistration
    {
        return $this->setProvider(Provider::type($token, $className));
    }

    public function value(string $token, mixed $value): self
    {
        $this->store(Provider::value($token, $value));
        return $this;
    }

    public function factory(string $token, callable $factory): BindingRegistration
    {
        return $this->setProvider(Provider::factory($token, $factory));
    }

    public function existing(string $token, string $existingToken): self
    {
        $this->store(Provider::existing($token, $existingToken));
        return $this;
    }

    public function addTypeFactory(TypeFactory $typeFactory): self
    {
        $this->typeFactories[] = $typeFactory;
        return $this;
    }

    public function setProvider(Provider $provider): BindingRegistration
    {
        $this->store($provider);
        return new BindingRegistration($this, $provider);
    }

    /** @internal Store a provider when no fluent registration is needed. */
    public function store(Provider $provider): void
    {
        $this->providers[$provider->token] = $provider;
        $this->revisions[$provider->token] = $this->revision($provider->token) + 1;
    }

    /** @internal */
    public function revision(string $token): int
    {
        return $this->revisions[$token] ?? 0;
    }

    /**
     * @return array<string, Provider>
     */
    public function providers(): array
    {
        return $this->providers;
    }

    /**
     * @return TypeFactory[]
     */
    public function typeFactories(): array
    {
        return $this->typeFactories;
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->providers);
    }
}
