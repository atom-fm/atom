<?php

declare(strict_types=1);

namespace Atom\Database\Driver;

/** @internal */
final class SqlServerIdentifiers
{
    public static function quote(string $name): string
    {
        return "[" . str_replace("]", "]]", $name) . "]";
    }

    public static function table(string $name): string
    {
        return implode(".", array_map(self::quote(...), explode(".", $name)));
    }
}
