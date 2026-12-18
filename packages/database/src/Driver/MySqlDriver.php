<?php

declare(strict_types=1);

namespace Atom\Database\Driver;

use Atom\Database\Migration\Driver\MySqlMigrationDriver;
use Atom\Database\Migration\Driver\MigrationDriverInterface;
use Atom\Database\Connection;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Lock\MySqlLockManager;
use Atom\Database\Schema\Compiler\MySqlSchemaCompiler;
use Atom\Database\Schema\Compiler\SchemaCompilerInterface;
use Atom\Database\Schema\Inspector\MySqlSchemaInspector;
use Atom\Database\Schema\Inspector\SchemaInspectorInterface;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Database\Schema\Reset\MySqlResetter;
use Atom\Sql\Compiler\MySqlCompiler;
use Atom\Sql\Compiler\QueryCompilerInterface;

final class MySqlDriver extends AbstractPdoDriver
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
        string $charset = "utf8mb4",
        array $options = []
    ) {
        $dsn = "mysql:dbname={$database};host={$host};charset={$charset}";
        if ($port !== null) {
            $dsn .= ";port={$port}";
        }

        parent::__construct($dsn, $username, $password, $options);
    }

    public function compiler(): QueryCompilerInterface
    {
        return new MySqlCompiler();
    }

    public function schemaCompiler(): SchemaCompilerInterface
    {
        return new MySqlSchemaCompiler();
    }

    public function schemaInspector(Connection $connection): SchemaInspectorInterface
    {
        return new MySqlSchemaInspector($connection);
    }

    public function migrationRepositoryDriver(): MigrationDriverInterface
    {
        return new MySqlMigrationDriver();
    }

    public function lockManager(Connection $connection): LockManagerInterface
    {
        return new MySqlLockManager($connection);
    }

    public function resetter(): ResetterInterface
    {
        return new MySqlResetter();
    }
}
