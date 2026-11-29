<?php

declare(strict_types=1);

namespace Atom\Components;

/** @internal */
final class FieldOption
{
    public static function part(mixed $option, string $name, mixed $fallback): mixed
    {
        if (is_array($option) && array_key_exists($name, $option)) {
            return $option[$name];
        }

        if (is_object($option) && isset($option->{$name})) {
            return $option->{$name};
        }

        if (is_scalar($option) || $option === null) {
            return $option;
        }

        return $fallback;
    }
}
