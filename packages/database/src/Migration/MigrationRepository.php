<?php

declare(strict_types=1);

namespace Atom\Database\Migration;

use Atom\Database\Connection;
use Atom\Database\Migration\Driver\MigrationDriverInterface;
use DateTimeImmutable;

final class MigrationRepository implements MigrationRepositoryInterface
{
    private readonly MigrationDriverInterface $driver;
    private ?bool $tableExists = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = "migrations",
        ?MigrationDriverInterface $driver = null
    ) {
        $this->driver = $driver ?? $this->connection->driver()->migrationRepositoryDriver();
    }

    /** @internal Only reuse the table check while the migration lock is held. */
    public function forRun(): self
    {
        $history = clone $this;
        $history->tableExists = $this->exists();
        return $history;
    }

    public function exists(): bool
    {
        if ($this->tableExists !== null) {
            return $this->tableExists;
        }

        return (int) $this->connection->scalar(
            $this->driver->tableExistsSql(),
            [":table" => $this->table]
        ) > 0;
    }

    public function create(): void
    {
        $this->connection->execute($this->driver->createTableSql($this->table));
        if ($this->tableExists !== null) {
            $this->tableExists = true;
        }
    }

    public function applied(): array
    {
        if (!$this->exists()) {
            return [];
        }

        $rows = $this->connection->all($this->driver->selectAppliedSql($this->table));

        return array_column($rows, "migration");
    }

    public function latestBatch(): int
    {
        if (!$this->exists()) {
            return 0;
        }

        return (int) ($this->connection->scalar($this->driver->latestBatchSql($this->table)) ?? 0);
    }

    public function batch(int $batch): array
    {
        if (!$this->exists()) {
            return [];
        }

        $rows = $this->connection->all(
            $this->driver->selectBatchSql($this->table),
            [":batch" => $batch]
        );

        return array_column($rows, "migration");
    }

    public function record(string $migration, int $batch): void
    {
        if (!$this->exists()) {
            $this->create();
        }

        $this->connection->execute(
            $this->driver->insertSql($this->table),
            [
                ":migration" => $migration,
                ":batch" => $batch,
                ":applied_at" => (new DateTimeImmutable())->format("Y-m-d H:i:s"),
            ]
        );
    }

    public function delete(string $migration): void
    {
        if (!$this->exists()) {
            return;
        }

        $this->connection->execute(
            $this->driver->deleteSql($this->table),
            [":migration" => $migration]
        );
    }

    public function driver(): MigrationDriverInterface
    {
        return $this->driver;
    }
}
