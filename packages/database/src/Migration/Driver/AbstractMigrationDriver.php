<?php

declare(strict_types=1);

namespace Atom\Database\Migration\Driver;

abstract readonly class AbstractMigrationDriver implements MigrationDriverInterface
{
    protected const string IDENTIFIER_QUOTE = '"';
    protected const string APPLIED_AT_TYPE = "DATETIME";

    public function createTableSql(string $table): string
    {
        $type = static::APPLIED_AT_TYPE;
        return "CREATE TABLE IF NOT EXISTS {$this->tableName($table)} (
            migration VARCHAR(255) NOT NULL PRIMARY KEY,
            batch INTEGER NOT NULL,
            applied_at {$type} NOT NULL
        )";
    }

    public function selectAppliedSql(string $table): string
    {
        return "SELECT migration FROM {$this->tableName($table)} ORDER BY batch ASC, migration ASC";
    }

    public function latestBatchSql(string $table): string
    {
        return "SELECT MAX(batch) FROM {$this->tableName($table)}";
    }

    public function selectBatchSql(string $table): string
    {
        return "SELECT migration FROM {$this->tableName($table)} WHERE batch = :batch ORDER BY migration DESC";
    }

    public function insertSql(string $table): string
    {
        return "INSERT INTO {$this->tableName($table)} (migration, batch, applied_at)
            VALUES (:migration, :batch, :applied_at)";
    }

    public function deleteSql(string $table): string
    {
        return "DELETE FROM {$this->tableName($table)} WHERE migration = :migration";
    }

    protected function tableName(string $table): string
    {
        return $this->quoteIdentifier($table);
    }

    public function quoteIdentifier(string $identifier): string
    {
        $quote = static::IDENTIFIER_QUOTE;
        return $quote . str_replace($quote, $quote . $quote, $identifier) . $quote;
    }
}
