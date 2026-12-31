<?php

declare(strict_types=1);

namespace Atom\Di;

final readonly class BindingRegistration
{
    public function __construct(private Bindings $bindings, private Provider $provider)
    {
    }

    public function scoped(): Bindings
    {
        $this->bindings->store($this->provider->scoped());
        return $this->bindings;
    }

    public function singleton(): Bindings
    {
        $this->bindings->store($this->provider->singleton());
        return $this->bindings;
    }

    public function transient(): Bindings
    {
        $this->bindings->store($this->provider->transient());
        return $this->bindings;
    }
}
