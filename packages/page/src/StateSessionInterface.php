<?php

declare(strict_types=1);

namespace Atom\Page;

interface StateSessionInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function put(string $key, mixed $value): void;
}
