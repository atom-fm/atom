<?php

declare(strict_types=1);

namespace Atom\Database;

use Atom\Database\Migration\Driver\MigrationDriverInterface;
use Atom\Database\Lock\LockManagerInterface;
use Atom\Database\Schema\Compiler\SchemaCompilerInterface;
use Atom\Database\Schema\Inspector\SchemaInspectorInterface;
use Atom\Database\Schema\Reset\ResetterInterface;
use Atom\Sql\Compiler\QueryCompilerInterface;
use PDO;

interface DriverInterface
{
    public function connect(): PDO;

    public function compiler(): QueryCompilerInterface;

    public function schemaCompiler(): SchemaCompilerInterface;

    public function schemaInspector(Connection $connection): SchemaInspectorInterface;

    public function migrationRepositoryDriver(): MigrationDriverInterface;

    public function lockManager(Connection $connection): LockManagerInterface;

    public function resetter(): ResetterInterface;
}
