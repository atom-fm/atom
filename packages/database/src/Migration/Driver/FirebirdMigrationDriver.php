<?php

declare(strict_types=1);

namespace Atom\Database\Migration\Driver;

use Atom\Database\Schema\Inspector\FirebirdSchemaInspector;

final readonly class FirebirdMigrationDriver extends AbstractMigrationDriver
{
    public function tableExistsSql(): string
    {
        return FirebirdSchemaInspector::TABLE_EXISTS_SQL;
    }

    public function createTableSql(string $table): string
    {
        $name = str_replace("'", "''", $table);
        $identifier = $this->quoteIdentifier($name);
        return "EXECUTE BLOCK AS BEGIN
            IF (NOT EXISTS (SELECT 1 FROM RDB\$RELATIONS WHERE RDB\$RELATION_NAME = '{$name}')) THEN
                EXECUTE STATEMENT 'CREATE TABLE {$identifier} (
                    migration VARCHAR(255) NOT NULL PRIMARY KEY, batch INTEGER NOT NULL, applied_at TIMESTAMP NOT NULL)';
            END";
    }

    public function selectAppliedSql(string $table): string
    {
        return "SELECT migration AS \"migration\" FROM {$this->quoteIdentifier($table)} ORDER BY batch, migration";
    }

    public function selectBatchSql(string $table): string
    {
        return "SELECT migration AS \"migration\" FROM {$this->quoteIdentifier($table)}
                WHERE batch = :batch ORDER BY migration DESC";
    }
}
