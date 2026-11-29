<?php

declare(strict_types=1);

namespace Atom\Components;

interface FieldErrorBag
{
    public function has(string $field): bool;

    public function first(string $field): ?string;
}
