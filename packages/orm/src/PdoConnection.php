<?php

declare(strict_types=1);

namespace Atom\Orm;

use Atom\Orm\Exception\UniqueViolationException;
use Atom\Sql\Command;
use Atom\Sql\Compiler\QueryCompilerInterface;
use Atom\Sql\InsertQuery;
use Closure;
use Atom\Sql\SelectQuery;
use Atom\Sql\SqlQueryInterface;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;

class PdoConnection
{
    private ?PDO $pdo = null;

    private ?QueryListenerInterface $queryListener = null;

    /** @var Closure(): PDO */
    private readonly Closure $connect;

    /** @param PDO|(Closure(): PDO) $connection */
    public function __construct(PDO|Closure $connection, private readonly QueryCompilerInterface $compiler)
    {
        $this->connect = $connection instanceof PDO ? static fn(): PDO => $connection : $connection;
    }

    /**
     * Observe statement SQL and execute time in milliseconds for the duration of the callback.
     *
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    public function withQueryListener(QueryListenerInterface $listener, Closure $callback): mixed
    {
        $previous = $this->swapQueryListener($listener);
        try {
            return $callback();
        } finally {
            $this->queryListener = $previous;
        }
    }

    /** Install a listener and return the previous one for restoration in a finally block. */
    public function swapQueryListener(?QueryListenerInterface $listener): ?QueryListenerInterface
    {
        $previous = $this->queryListener;
        $this->queryListener = $listener;
        return $previous;
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= ($this->connect)();
    }

    public function compile(SqlQueryInterface $query): Command
    {
        return $this->compiler->compile($query);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function execute(string|SqlQueryInterface|Command $query, array $parameters = []): int
    {
        $statement = $this->runStatement($query, $parameters);
        $count = $statement->rowCount();
        $statement->closeCursor();

        return $count;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<int, array<string, mixed>>
     */
    public function all(string|SqlQueryInterface|Command $query, array $parameters = []): array
    {
        $statement = $this->runStatement($query, $parameters);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        $statement->closeCursor();

        return $rows;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>|null
     */
    public function first(string|SqlQueryInterface|Command $query, array $parameters = []): ?array
    {
        $statement = $this->runStatement($query, $parameters);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        $statement->closeCursor();

        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function scalar(string|SqlQueryInterface|Command $query, array $parameters = []): mixed
    {
        $statement = $this->runStatement($query, $parameters);
        $value = $statement->fetchColumn();
        $statement->closeCursor();

        return $value;
    }

    /** @return ($keyed is true ? array<array-key, mixed> : list<mixed>) */
    public function pluck(SelectQuery $query, bool $keyed): array
    {
        $statement = $this->runStatement($query, []);
        $values = $statement->fetchAll($keyed ? PDO::FETCH_KEY_PAIR : PDO::FETCH_COLUMN);
        $statement->closeCursor();

        return $values;
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return $this->pdo()->lastInsertId($name);
    }

    /**
     * @internal
     * @return array{int, string|false}
     */
    public function insertWithGeneratedKey(InsertQuery $query, string $column): array
    {
        $driver = $this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === "sqlsrv") {
            $command = $this->compile($query);
            // Keep the identity lookup in the insert scope even when triggers generate their own IDs.
            $statement = $this->runStatement(new Command(
                $command->sql . "; SELECT @@ROWCOUNT AS affected, SCOPE_IDENTITY() AS generated_id",
                $command->parameters,
            ), []);
            try {
                do {
                    // The driver may return row counts and trigger results before the final SELECT.
                    $row = $statement->columnCount() > 0 ? $statement->fetch(PDO::FETCH_ASSOC) : false;
                } while ($statement->nextRowset());
            } finally {
                $statement->closeCursor();
            }
            if (!is_array($row) || !array_key_exists("affected", $row)) {
                throw new \UnexpectedValueException("SQL Server did not return the insert result.");
            }

            return [(int) $row["affected"], isset($row["generated_id"]) ? (string) $row["generated_id"] : false];
        }
        if (in_array($driver, ["pgsql", "firebird"], true)) {
            $command = $this->compile($query);
            $identifier = '"' . str_replace('"', '""', $column) . '"';
            $id = $this->scalar(new Command($command->sql . " RETURNING " . $identifier, $command->parameters));

            return $id === false ? [0, false] : [1, (string) $id];
        }

        $affected = $this->execute($query);

        return [$affected, $affected > 0 ? $this->lastInsertId() : false];
    }

    /** Release our active handle. A subsequent query uses the configured connection factory. */
    public function disconnect(): void
    {
        try {
            $this->rollBackIfActive();
        } finally {
            $this->pdo = null;
            $this->queryListener = null;
        }
    }

    /** Roll back unfinished work without opening a lazy connection. */
    public function rollBackIfActive(): void
    {
        if ($this->pdo?->inTransaction() && !$this->pdo->rollBack()) {
            throw new \RuntimeException("Failed to roll back the database transaction.");
        }
    }

    public function transaction(callable $callback): mixed
    {
        $pdo = $this->pdo();
        $pdo->beginTransaction();

        try {
            $result = $callback($this);
            $pdo->commit();
            return $result;
        } catch (Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $throwable;
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function runStatement(string|SqlQueryInterface|Command $query, array $parameters): PDOStatement
    {
        $statement = $this->prepare($query, $parameters);
        $listener = $this->queryListener;
        $start = $listener === null ? 0 : hrtime(true);

        try {
            $statement->execute();
        } catch (PDOException $exception) {
            [$sqlState, $driverCode] = array_pad($exception->errorInfo ?? [], 2, null);
            $isUniqueViolation = match ($this->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)) {
                "sqlite" => in_array((int) $driverCode, [1555, 2067], true),
                "mysql" => (int) $driverCode === 1062,
                "pgsql" => $sqlState === "23505",
                "sqlsrv" => in_array((int) $driverCode, [2601, 2627], true),
                "firebird" => (int) $driverCode === -803,
                default => false,
            };

            throw $isUniqueViolation ? new UniqueViolationException($exception) : $exception;
        } finally {
            if ($listener !== null) {
                $listener->record($statement->queryString, (hrtime(true) - $start) / 1_000_000);
            }
        }

        return $statement;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function prepare(string|SqlQueryInterface|Command $query, array $parameters): PDOStatement
    {
        $command = match (true) {
            is_string($query) => new Command($query),
            $query instanceof Command => $query,
            default => $this->compile($query),
        };
        $statement = $this->pdo()->prepare($command->sql);

        $bindings = [];
        foreach ([$command->parameters, $parameters] as $source) {
            foreach ($source as $name => $value) {
                $key = is_string($name) ? ":" . ltrim($name, ":") : $name;
                $bindings[$key] = $value;
            }
        }

        foreach ($bindings as $name => $value) {
            $statement->bindValue($name, $value, $this->parameterType($value));
        }

        return $statement;
    }

    private function parameterType(mixed $value): int
    {
        return match (true) {
            is_int($value) => PDO::PARAM_INT,
            is_bool($value) => PDO::PARAM_BOOL,
            $value === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }
}
