<?php

declare(strict_types=1);

namespace Atom\Database\Driver;

use Atom\Database\Connection;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Lock\PostgresLockManager;
use Atom\Database\Migration\Driver\MigrationDriverInterface;
use Atom\Database\Migration\Driver\PostgresMigrationDriver;
use Atom\Database\Schema\Compiler\PostgresSchemaCompiler;
use Atom\Database\Schema\Compiler\SchemaCompilerInterface;
use Atom\Database\Schema\Inspector\PostgresSchemaInspector;
use Atom\Database\Schema\Inspector\SchemaInspectorInterface;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Database\Schema\Reset\PostgresResetter;
use Atom\Sql\Compiler\PostgresCompiler;
use Atom\Sql\Compiler\QueryCompilerInterface;

final class PostgresDriver extends AbstractPdoDriver implements TransactionalSchemaInterface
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
        $dsn = "pgsql:dbname={$database};host={$host}";
        if ($port !== null) {
            $dsn .= ";port={$port}";
        }

        parent::__construct($dsn, $username, $password, $options);
    }

    public function compiler(): QueryCompilerInterface
    {
        return new PostgresCompiler();
    }

    public function schemaCompiler(): SchemaCompilerInterface
    {
        return new PostgresSchemaCompiler();
    }

    public function schemaInspector(Connection $connection): SchemaInspectorInterface
    {
        return new PostgresSchemaInspector($connection);
    }

    public function migrationRepositoryDriver(): MigrationDriverInterface
    {
        return new PostgresMigrationDriver();
    }

    public function lockManager(Connection $connection): LockManagerInterface
    {
        return new PostgresLockManager($connection);
    }

    public function resetter(): ResetterInterface
    {
        return new PostgresResetter();
    }
}
