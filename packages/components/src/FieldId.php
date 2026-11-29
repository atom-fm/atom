<?php

declare(strict_types=1);

namespace Atom\Components;

/** @internal */
final class FieldId
{
    public static function fromName(string $name): string
    {
        return str_replace([".", "[", "]"], "-", $name);
    }
}
