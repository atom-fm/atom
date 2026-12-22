<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Reset;

use Atom\Database\Connection;

final readonly class SqlServerResetter implements ResetterInterface
{
    public function reset(Connection $connection): void
    {
        $reset = static function () use ($connection): void {
            $tables = $connection->all("SELECT QUOTENAME(SCHEMA_NAME(schema_id)) + '.' + QUOTENAME(name) AS target
                FROM sys.tables WHERE schema_id = SCHEMA_ID() AND is_ms_shipped = 0");
            $keys = $connection->all("SELECT QUOTENAME(SCHEMA_NAME(t.schema_id)) + '.' + QUOTENAME(t.name) AS target,
                QUOTENAME(f.name) AS constraint_name FROM sys.foreign_keys f
                JOIN sys.tables t ON t.object_id = f.parent_object_id
                WHERE t.schema_id = SCHEMA_ID() AND t.is_ms_shipped = 0");
            foreach ($keys as $key) {
                $connection->execute("ALTER TABLE {$key['target']} DROP CONSTRAINT {$key['constraint_name']}");
            }
            foreach ($tables as $table) {
                $connection->execute("DROP TABLE {$table['target']}");
            }
        };
        if ($connection->pdo()->inTransaction()) {
            $reset();
        } else {
            $connection->transaction($reset);
        }
    }
}
