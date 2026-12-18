<?php

declare(strict_types=1);

namespace Atom\Sql;

final class Query
{
    public static function select(string $table): SelectQuery
    {
        return (new SelectQuery())->from($table);
    }

    public static function insert(string $table): InsertQuery
    {
        return (new InsertQuery())->into($table);
    }

    /**
     * @param array<string, mixed>|array<int, array<string, mixed>> $values
     * @param string|list<string> $uniqueBy
     * @param list<string>|null $update
     */
    public static function upsert(string $table, array $values, string|array $uniqueBy, ?array $update = null): UpsertQuery
    {
        return new UpsertQuery($table, $values, $uniqueBy, $update);
    }

    public static function update(string $table): UpdateQuery
    {
        return (new UpdateQuery())->table($table);
    }

    public static function delete(string $table): DeleteQuery
    {
        return (new DeleteQuery())->from($table);
    }
}
