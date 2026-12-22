<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Inspector;

use Atom\Database\Connection;

final readonly class FirebirdSchemaInspector implements SchemaInspectorInterface
{
    public const string TABLE_EXISTS_SQL = 'SELECT COUNT(*) FROM RDB$RELATIONS
        WHERE RDB$RELATION_NAME = :table AND RDB$VIEW_BLR IS NULL AND RDB$SYSTEM_FLAG = 0';

    public function __construct(private Connection $connection)
    {
    }

    public function hasTable(string $table): bool
    {
        return (int) $this->connection->scalar(self::TABLE_EXISTS_SQL, ["table" => $table]) > 0;
    }

    public function hasColumn(string $table, string $column): bool
    {
        return in_array($column, $this->columns($table), true);
    }

    public function columns(string $table): array
    {
        $rows = $this->connection->all(
            'SELECT TRIM(TRAILING FROM RDB$FIELD_NAME) AS "name" FROM RDB$RELATION_FIELDS
             WHERE RDB$RELATION_NAME = :table ORDER BY RDB$FIELD_POSITION',
            ["table" => $table]
        );
        return array_column($rows, "name");
    }
}
