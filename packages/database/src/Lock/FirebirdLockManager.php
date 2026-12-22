<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

use Closure;
use PDO;
use PDOException;

final readonly class FirebirdLockManager implements LockManagerInterface
{
    public const string TABLE = "atom_migration_locks";

    /** @param Closure(): PDO $connect */
    public function __construct(private Closure $connect)
    {
    }

    public function acquire(string $name): ?Lock
    {
        // Keep the row lock on a dedicated attachment while migrations commit independently.
        $pdo = ($this->connect)();
        $table = '"' . self::TABLE . '"';
        $this->ensureExists($pdo,
            'SELECT 1 FROM RDB$RELATIONS WHERE RDB$RELATION_NAME = \'' . self::TABLE . "'",
            "CREATE TABLE {$table} (lock_key CHAR(64) CHARACTER SET ASCII PRIMARY KEY)"
        );
        $key = hash("sha256", $name);
        $select = "SELECT lock_key FROM {$table} WHERE lock_key = '{$key}'";
        $this->ensureExists($pdo, $select, "INSERT INTO {$table} (lock_key) VALUES ('{$key}')");

        $pdo->beginTransaction();
        $statement = $pdo->query($select . " WITH LOCK SKIP LOCKED");
        $acquired = $statement->fetchColumn() !== false;
        $statement->closeCursor();
        if (!$acquired) {
            $pdo->rollBack();
            return null;
        }
        return new Lock(static fn() => $pdo->rollBack());
    }

    private function ensureExists(PDO $pdo, string $select, string $create): void
    {
        if ($this->exists($pdo, $select)) {
            return;
        }
        try {
            $pdo->exec($create);
        } catch (PDOException $error) {
            // Another runner can commit the same table or key between our read and write.
            if (!$this->exists($pdo, $select)) {
                throw $error;
            }
        }
    }

    /** @phpstan-impure A competing attachment can commit between reads. */
    private function exists(PDO $pdo, string $select): bool
    {
        $statement = $pdo->query($select);
        $exists = $statement->fetchColumn() !== false;
        $statement->closeCursor();
        return $exists;
    }
}
