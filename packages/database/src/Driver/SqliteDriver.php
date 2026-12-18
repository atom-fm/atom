<?php

declare(strict_types=1);

namespace Atom\Database\Driver;

use Atom\Database\Migration\Driver\SqliteMigrationDriver;
use Atom\Database\Migration\Driver\MigrationDriverInterface;
use Atom\Database\Connection;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Lock\FileLockManager;
use Atom\Database\Lock\MemoryLockManager;
use Atom\Database\Schema\Compiler\SchemaCompilerInterface;
use Atom\Database\Schema\Compiler\SqliteSchemaCompiler;
use Atom\Database\Schema\Inspector\SchemaInspectorInterface;
use Atom\Database\Schema\Inspector\SqliteSchemaInspector;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Database\Schema\Reset\SqliteResetter;
use Atom\Sql\Compiler\QueryCompilerInterface;
use Atom\Sql\Compiler\SqliteCompiler;
use PDO;
use WeakMap;

final class SqliteDriver extends AbstractPdoDriver implements TransactionalSchemaInterface
{
    /** @var WeakMap<Connection, MemoryLockManager> */
    private WeakMap $memoryLocks;

    /**
     * @param array<int, mixed> $options
     */
    public function __construct(private string $path, array $options = [])
    {
        parent::__construct("sqlite:{$path}", null, null, $options);
    }

    public static function memory(array $options = []): self
    {
        return new self(":memory:", $options);
    }

    public function connect(): PDO
    {
        $pdo = parent::connect();
        $pdo->setAttribute(PDO::SQLITE_ATTR_EXTENDED_RESULT_CODES, true);
        $pdo->exec("PRAGMA foreign_keys = ON");

        return $pdo;
    }

    public function compiler(): QueryCompilerInterface
    {
        return new SqliteCompiler();
    }

    public function schemaCompiler(): SchemaCompilerInterface
    {
        return new SqliteSchemaCompiler();
    }

    public function schemaInspector(Connection $connection): SchemaInspectorInterface
    {
        return new SqliteSchemaInspector($connection);
    }

    public function migrationRepositoryDriver(): MigrationDriverInterface
    {
        return new SqliteMigrationDriver();
    }

    public function lockManager(Connection $connection): LockManagerInterface
    {
        if ($this->path === ":memory:" || $this->path === "") {
            $this->memoryLocks ??= new WeakMap();
            return $this->memoryLocks[$connection] ??= new MemoryLockManager();
        }

        $path = realpath($this->path) ?: $this->path;
        $file = basename($path);

        return new FileLockManager(dirname($path), PHP_OS_FAMILY === "Windows" ? strtolower($file) : $file);
    }

    public function resetter(): ResetterInterface
    {
        return new SqliteResetter();
    }
}
