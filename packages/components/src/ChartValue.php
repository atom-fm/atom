<?php

declare(strict_types=1);

namespace Atom\Components;

/** @internal */
final class ChartValue
{
    /** @phpstan-assert-if-true =int|float $value */
    public static function isFinite(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite($value);
    }
}
