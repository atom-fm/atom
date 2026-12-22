<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Inspector;

use Atom\Database\Connection;
use Atom\Database\Driver\SqlServerIdentifiers;

final readonly class SqlServerSchemaInspector implements SchemaInspectorInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function hasTable(string $table): bool
    {
        return (int) $this->connection->scalar(
            "SELECT COUNT(*) FROM sys.tables WHERE object_id = OBJECT_ID(:table, N'U')",
            ["table" => SqlServerIdentifiers::table($table)]
        ) > 0;
    }

    public function hasColumn(string $table, string $column): bool
    {
        return (int) $this->connection->scalar(
            "SELECT COUNT(*) FROM sys.columns WHERE object_id = OBJECT_ID(:table, N'U') AND name = :column",
            ["table" => SqlServerIdentifiers::table($table), "column" => $column]
        ) > 0;
    }

    public function columns(string $table): array
    {
        return array_column($this->connection->all(
            "SELECT name FROM sys.columns WHERE object_id = OBJECT_ID(:table, N'U') ORDER BY column_id",
            ["table" => SqlServerIdentifiers::table($table)]
        ), "name");
    }
}
