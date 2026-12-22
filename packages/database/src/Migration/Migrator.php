<?php

declare(strict_types=1);

namespace Atom\Database\Migration;

use Atom\Database\Connection;
use Atom\Database\Driver\SqlServerDriver;
use Atom\Database\Driver\TransactionalSchemaInterface;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Migration\Driver\FirebirdMigrationDriver;
use Atom\Database\Schema\Schema;
use Atom\Database\Schema\SchemaPlan;
use RuntimeException;
use Throwable;

final readonly class Migrator
{
    public function __construct(
        private Connection $connection,
        private MigrationRepositoryInterface $repository,
        private LockManagerInterface $locks,
        private MigrationDiscovery $discovery,
        private MigrationOptions $options
    ) {
    }

    public static function create(Connection $connection, string $directory, string $namespace = ""): self
    {
        return new self(
            $connection,
            new MigrationRepository($connection),
            $connection->driver()->lockManager($connection),
            new MigrationDiscovery(),
            new MigrationOptions($directory, $namespace)
        );
    }

    /**
     * @return MigrationDefinition[]
     */
    public function all(): array
    {
        return $this->discovery->discover($this->options);
    }

    /**
     * @return MigrationDefinition[]
     */
    public function pending(): array
    {
        return $this->pendingFrom($this->all(), $this->repository);
    }

    private function lockedHistory(): MigrationRepositoryInterface
    {
        return $this->repository instanceof MigrationRepository
            ? $this->repository->forRun()
            : $this->repository;
    }

    /**
     * @param MigrationDefinition[] $definitions
     * @return MigrationDefinition[]
     */
    private function pendingFrom(array $definitions, MigrationRepositoryInterface $history): array
    {
        $applied = array_flip($history->applied());

        return array_values(array_filter(
            $definitions,
            static fn(MigrationDefinition $migration): bool => !isset($applied[$migration->name])
        ));
    }

    /**
     * @return MigrationStatus[]
     */
    public function status(): array
    {
        $applied = array_flip($this->repository->applied());

        return array_map(
            static fn(MigrationDefinition $migration): MigrationStatus => new MigrationStatus(
                $migration->name,
                isset($applied[$migration->name])
            ),
            $this->all()
        );
    }

    /** @param (callable(): void)|null $beforeMigrations Runs under the lock after discovery and before reading migration history. */
    public function run(?callable $beforeMigrations = null, bool $requireDirectory = false): MigrationRunResult
    {
        $lock = $this->locks->acquire("migrations");
        if ($lock === null) {
            throw new RuntimeException("Migrations are already running.");
        }

        try {
            $definitions = $this->discovery->discover($this->options, $requireDirectory);
            if ($beforeMigrations !== null) {
                $beforeMigrations();
            }

            $history = $this->lockedHistory();
            $pending = $this->pendingFrom($definitions, $history);
            if ($pending === []) {
                return new MigrationRunResult([]);
            }

            // Firebird needs committed table metadata before it can prepare the history insert.
            if ($history instanceof MigrationRepository
                && $history->driver() instanceof FirebirdMigrationDriver
                && !$history->exists()
            ) {
                if ($this->connection->pdo()->inTransaction()) {
                    throw new RuntimeException("Create the Firebird migration history table before starting the outer transaction.");
                }
                $history->create();
            }
            $batch = $history->latestBatch() + 1;
            $migrated = [];

            foreach ($pending as $migration) {
                $this->executeMigration($migration, "up", fn() => $history->record($migration->name, $batch));
                $migrated[] = $migration->name;
            }

            return new MigrationRunResult($migrated);
        } finally {
            $lock->release();
        }
    }

    public function rollback(int $steps = 1): MigrationRollbackResult
    {
        $lock = $this->locks->acquire("migrations");
        if ($lock === null) {
            throw new RuntimeException("Migrations are already running.");
        }

        try {
            $history = $this->lockedHistory();
            $latestBatch = $history->latestBatch();
            if ($latestBatch === 0) {
                return new MigrationRollbackResult([]);
            }

            $steps = max(1, $steps);
            $definitions = [];
            foreach ($this->all() as $definition) {
                $definitions[$definition->name] = $definition;
            }

            $rolledBack = [];
            for ($batch = $latestBatch; $batch >= 1 && $steps > 0; $batch--, $steps--) {
                foreach ($history->batch($batch) as $migration) {
                    if (!isset($definitions[$migration])) {
                        throw new RuntimeException("Migration '{$migration}' was recorded but its file was not found.");
                    }

                    $this->executeMigration($definitions[$migration], "down", fn() => $history->delete($migration));
                    $rolledBack[] = $migration;
                }
            }

            return new MigrationRollbackResult($rolledBack);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, string[]>
     */
    public function sql(): array
    {
        $sql = [];

        foreach ($this->pending() as $migration) {
            $sql[$migration->name] = $this->plan($migration, "up")->sql();
        }

        return $sql;
    }

    private function plan(MigrationDefinition $definition, string $method): SchemaPlan
    {
        $migration = $definition->create();
        $schema = new Schema($this->connection->driver()->schemaInspector($this->connection));
        $migration->{$method}($schema);

        return $this->connection->driver()->schemaCompiler()->compile($schema);
    }

    /** @param callable(): void $updateHistory */
    private function executeMigration(MigrationDefinition $definition, string $method, callable $updateHistory): void
    {
        $this->withSchemaTransaction(function () use ($definition, $method, $updateHistory): void {
            foreach ($this->plan($definition, $method)->commands() as $command) {
                $this->connection->execute($command);
            }
            $updateHistory();
        });
    }

    /** @param callable(): void $execute */
    private function withSchemaTransaction(callable $execute): void
    {
        if (!$this->connection->driver() instanceof TransactionalSchemaInterface) {
            $execute();
            return;
        }

        if (!$this->connection->pdo()->inTransaction()) {
            $this->connection->transaction($execute);
            return;
        }

        $this->withSavepoint($execute);
    }

    /** @param callable(): void $execute */
    private function withSavepoint(callable $execute): void
    {
        if ($this->connection->driver() instanceof SqlServerDriver) {
            $this->connection->execute("SAVE TRANSACTION atom_migration");
            try {
                $execute();
            } catch (Throwable $error) {
                $this->connection->execute("IF XACT_STATE() = 1 ROLLBACK TRANSACTION atom_migration");
                throw $error;
            }
            return;
        }
        $this->connection->execute("SAVEPOINT atom_migration");
        try {
            $execute();
        } catch (Throwable $error) {
            // SQLite can roll back the entire transaction, including the savepoint.
            if ($this->connection->pdo()->inTransaction()) {
                $this->connection->execute("ROLLBACK TO SAVEPOINT atom_migration");
                $this->connection->execute("RELEASE SAVEPOINT atom_migration");
            }
            throw $error;
        }
        $this->connection->execute("RELEASE SAVEPOINT atom_migration");
    }
}
