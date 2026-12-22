<?php

declare(strict_types=1);

namespace Atom\Database\Migration\Driver;

use Atom\Database\Driver\SqlServerIdentifiers;

final readonly class SqlServerMigrationDriver extends AbstractMigrationDriver
{
    public function tableExistsSql(): string
    {
        return "SELECT COUNT(*) FROM sys.tables WHERE object_id = OBJECT_ID(:table, N'U')";
    }

    public function createTableSql(string $table): string
    {
        $target = $this->tableName($table);
        $literal = str_replace("'", "''", $target);
        return "IF OBJECT_ID(N'{$literal}', N'U') IS NULL CREATE TABLE {$target} (
            migration NVARCHAR(255) NOT NULL PRIMARY KEY, batch INT NOT NULL, applied_at DATETIME2 NOT NULL)";
    }

    protected function tableName(string $table): string
    {
        return SqlServerIdentifiers::table($table);
    }

    public function quoteIdentifier(string $identifier): string
    {
        return SqlServerIdentifiers::quote($identifier);
    }
}
