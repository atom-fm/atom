<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Driver;

use Atom\Database\DriverInterface;
use Atom\Database\Driver\MySqlDriver;
use Atom\Database\Driver\PostgresDriver;
use Atom\Database\Driver\SqliteDriver;
use Atom\Database\Driver\TransactionalSchemaInterface;
use Atom\Database\Migration\Driver\MySqlMigrationDriver;
use Atom\Database\Migration\Driver\PostgresMigrationDriver;
use Atom\Database\Migration\Driver\SqliteMigrationDriver;
use Atom\Database\Lock\MemoryLockManager;
use Atom\Database\Lock\MySqlLockManager;
use Atom\Database\Lock\PostgresLockManager;
use Atom\Database\Schema\Compiler\MySqlSchemaCompiler;
use Atom\Database\Schema\Compiler\PostgresSchemaCompiler;
use Atom\Database\Schema\Compiler\SqliteSchemaCompiler as DatabaseSqliteSchemaCompiler;
use Atom\Database\Schema\Inspector\MySqlSchemaInspector;
use Atom\Database\Schema\Inspector\PostgresSchemaInspector;
use Atom\Database\Schema\Inspector\SqliteSchemaInspector;
use Atom\Database\Schema\Reset\MySqlResetter;
use Atom\Database\Schema\Reset\PostgresResetter;
use Atom\Database\Schema\Reset\SqliteResetter;
use Atom\Sql\Compiler\MySqlCompiler;
use Atom\Sql\Compiler\PostgresCompiler;
use Atom\Sql\Compiler\SqliteCompiler;
use Atom\Database\Connection;
use PHPUnit\Framework\TestCase;

final class DatabaseDriverTest extends TestCase
{
    public function testMySqlDriverProvidesCompiler(): void
    {
        $driver = new MySqlDriver("atom", "localhost", "root", "secret");

        $this->assertNotInstanceOf(TransactionalSchemaInterface::class, $driver);
        $this->assertInstanceOf(DriverInterface::class, $driver);
        $this->assertInstanceOf(MySqlCompiler::class, $driver->compiler());
        $this->assertInstanceOf(MySqlSchemaCompiler::class, $driver->schemaCompiler());
        $this->assertInstanceOf(MySqlSchemaInspector::class, $driver->schemaInspector(new Connection($driver)));
        $this->assertInstanceOf(MySqlMigrationDriver::class, $driver->migrationRepositoryDriver());
        $this->assertInstanceOf(MySqlLockManager::class, $driver->lockManager(new Connection($driver)));
        $this->assertInstanceOf(MySqlResetter::class, $driver->resetter());
    }

    public function testSqliteDriverProvidesCompiler(): void
    {
        $driver = SqliteDriver::memory();

        $this->assertInstanceOf(TransactionalSchemaInterface::class, $driver);
        $this->assertInstanceOf(DriverInterface::class, $driver);
        $this->assertInstanceOf(SqliteCompiler::class, $driver->compiler());
        $this->assertInstanceOf(DatabaseSqliteSchemaCompiler::class, $driver->schemaCompiler());
        $this->assertInstanceOf(SqliteSchemaInspector::class, $driver->schemaInspector(new Connection($driver)));
        $this->assertInstanceOf(SqliteMigrationDriver::class, $driver->migrationRepositoryDriver());
        $this->assertInstanceOf(MemoryLockManager::class, $driver->lockManager(new Connection($driver)));
        $this->assertInstanceOf(SqliteResetter::class, $driver->resetter());
    }

    public function testPostgresDriverProvidesCompiler(): void
    {
        $driver = new PostgresDriver("atom", "localhost", "root", "secret");

        $this->assertInstanceOf(TransactionalSchemaInterface::class, $driver);
        $this->assertInstanceOf(DriverInterface::class, $driver);
        $this->assertInstanceOf(PostgresCompiler::class, $driver->compiler());
        $this->assertInstanceOf(PostgresSchemaCompiler::class, $driver->schemaCompiler());
        $this->assertInstanceOf(PostgresSchemaInspector::class, $driver->schemaInspector(new Connection($driver)));
        $this->assertInstanceOf(PostgresMigrationDriver::class, $driver->migrationRepositoryDriver());
        $this->assertInstanceOf(PostgresLockManager::class, $driver->lockManager(new Connection($driver)));
        $this->assertInstanceOf(PostgresResetter::class, $driver->resetter());
    }
}
