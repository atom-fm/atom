<?php

declare(strict_types=1);

namespace Atom\Orm;

use RuntimeException;

/** @internal The database shared by models and database facades. */
final class DefaultDatabase
{
    private static ?Db $db = null;

    public static function set(Db $db): void
    {
        self::$db = $db;
    }

    public static function clearIfCurrent(Db $db): void
    {
        if (self::$db === $db) {
            self::$db = null;
        }
    }

    public static function get(): Db
    {
        return self::$db ?? throw new RuntimeException("No database has been configured for models.");
    }
}
