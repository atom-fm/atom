<?php

declare(strict_types=1);

namespace Atom\Orm\Facades;

use Atom\Orm\Db as Database;
use Atom\Orm\DbSelect;
use Atom\Orm\DefaultDatabase;

final class Db
{
    /**
     * @param array<string, DbSelect<*>> $queries
     * @return array<string, int>
     */
    public static function counts(array $queries): array
    {
        return DefaultDatabase::get()->counts($queries);
    }

    /**
     * @template T
     * @param callable(Database): T $callback
     * @return T
     */
    public static function transaction(callable $callback): mixed
    {
        return DefaultDatabase::get()->transaction($callback);
    }
}
