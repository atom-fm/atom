<?php

declare(strict_types=1);

namespace Atom\Page;

use Closure;

/** Bridge the host's session methods without depending on its HTTP layer. */
final readonly class StateSession implements StateSessionInterface
{
    public function __construct(private Closure $read, private Closure $write) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return ($this->read)($key) ?? $default;
    }

    public function put(string $key, mixed $value): void
    {
        ($this->write)($key, $value);
    }
}
