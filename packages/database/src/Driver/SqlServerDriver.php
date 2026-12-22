<?php

declare(strict_types=1);

namespace Atom\Database\Driver;

use Atom\Database\Connection;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Lock\SqlServerLockManager;
use Atom\Database\Migration\Driver\MigrationDriverInterface;
use Atom\Database\Migration\Driver\SqlServerMigrationDriver;
use Atom\Database\Schema\Compiler\SqlServerSchemaCompiler;
use Atom\Database\Schema\Compiler\SchemaCompilerInterface;
use Atom\Database\Schema\Inspector\SqlServerSchemaInspector;
use Atom\Database\Schema\Inspector\SchemaInspectorInterface;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Database\Schema\Reset\SqlServerResetter;
use Atom\Sql\Compiler\SqlServerCompiler;
use Atom\Sql\Compiler\QueryCompilerInterface;

final class SqlServerDriver extends AbstractPdoDriver implements TransactionalSchemaInterface
{
    /**
     * @param array<int, mixed> $options
     */
    public function __construct(
        string $database,
        string $host = "localhost",
        ?string $username = null,
        ?string $password = null,
        ?int $port = null,
        array $options = []
    ) {
        if (strpbrk($database . $host, ";{}\0") !== false) {
            throw new \InvalidArgumentException("SQL Server host and database names cannot contain DSN delimiters.");
        }
        $server = $host . ($port === null ? "" : ",{$port}");
        $dsn = "sqlsrv:Server={$server};Database={$database}";

        parent::__construct($dsn, $username, $password, $options);
    }

    public function compiler(): QueryCompilerInterface
    {
        return new SqlServerCompiler();
    }

    public function schemaCompiler(): SchemaCompilerInterface
    {
        return new SqlServerSchemaCompiler();
    }

    public function schemaInspector(Connection $connection): SchemaInspectorInterface
    {
        return new SqlServerSchemaInspector($connection);
    }

    public function migrationRepositoryDriver(): MigrationDriverInterface
    {
        return new SqlServerMigrationDriver();
    }

    public function lockManager(Connection $connection): LockManagerInterface
    {
        return new SqlServerLockManager($connection);
    }

    public function resetter(): ResetterInterface
    {
        return new SqlServerResetter();
    }
}
