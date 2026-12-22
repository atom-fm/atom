<?php

declare(strict_types=1);

namespace Atom\Database\Driver;

use Atom\Database\Connection;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Lock\FirebirdLockManager;
use Atom\Database\Migration\Driver\MigrationDriverInterface;
use Atom\Database\Migration\Driver\FirebirdMigrationDriver;
use Atom\Database\Schema\Compiler\FirebirdSchemaCompiler;
use Atom\Database\Schema\Compiler\SchemaCompilerInterface;
use Atom\Database\Schema\Inspector\FirebirdSchemaInspector;
use Atom\Database\Schema\Inspector\SchemaInspectorInterface;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Database\Schema\Reset\FirebirdResetter;
use Atom\Sql\Compiler\FirebirdCompiler;
use Atom\Sql\Compiler\QueryCompilerInterface;
use PDO;

final class FirebirdDriver extends AbstractPdoDriver implements TransactionalSchemaInterface
{
    /**
     * @param array<int, mixed> $options
     */
    public function __construct(
        string $database,
        ?string $host = "localhost",
        ?string $username = null,
        ?string $password = null,
        ?int $port = null,
        string $charset = "UTF8",
        array $options = []
    ) {
        $server = $host === null ? "" : $host . ($port === null ? "" : "/{$port}") . ":";
        $dsn = "firebird:dbname={$server}{$database};charset={$charset};dialect=3";

        parent::__construct($dsn, $username, $password, $options);
    }

    public function compiler(): QueryCompilerInterface
    {
        return new FirebirdCompiler();
    }

    public function schemaCompiler(): SchemaCompilerInterface
    {
        return new FirebirdSchemaCompiler();
    }

    public function schemaInspector(Connection $connection): SchemaInspectorInterface
    {
        return new FirebirdSchemaInspector($connection);
    }

    public function migrationRepositoryDriver(): MigrationDriverInterface
    {
        return new FirebirdMigrationDriver();
    }

    public function lockManager(Connection $connection): LockManagerInterface
    {
        return new FirebirdLockManager(fn(): PDO => $this->openConnection(
            [PDO::ATTR_PERSISTENT => false, PDO::ATTR_AUTOCOMMIT => true] + $this->options
        ));
    }

    public function resetter(): ResetterInterface
    {
        return new FirebirdResetter();
    }
}
