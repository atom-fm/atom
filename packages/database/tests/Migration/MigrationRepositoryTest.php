<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Migration;

use Atom\Database\Connection;
use Atom\Database\Driver\SqliteDriver;
use Atom\Database\Migration\MigrationRepository;
use Atom\Database\Migration\Driver\MySqlMigrationDriver;
use Atom\Database\Migration\Driver\PostgresMigrationDriver;
use Atom\Database\Migration\Driver\SqliteMigrationDriver;
use PHPUnit\Framework\TestCase;

final class MigrationRepositoryTest extends TestCase
{
    public function testCreatesRepositoryTable(): void
    {
        $repository = $this->repository();

        $this->assertInstanceOf(SqliteMigrationDriver::class, $repository->driver());
        $this->assertFalse($repository->exists());

        $repository->create();

        $this->assertTrue($repository->exists());
        $this->assertSame([], $repository->applied());
        $this->assertSame(0, $repository->latestBatch());
    }

    public function testRecordsAndListsAppliedMigrations(): void
    {
        $repository = $this->repository();

        $repository->record("2026_01_01_000001_create_users", 1);
        $repository->record("2026_01_01_000002_create_posts", 1);
        $repository->record("2026_01_02_000001_add_email_to_users", 2);

        $this->assertSame([
            "2026_01_01_000001_create_users",
            "2026_01_01_000002_create_posts",
            "2026_01_02_000001_add_email_to_users",
        ], $repository->applied());
        $this->assertSame(2, $repository->latestBatch());
        $this->assertSame(["2026_01_02_000001_add_email_to_users"], $repository->batch(2));
        $this->assertSame([
            "2026_01_01_000002_create_posts",
            "2026_01_01_000001_create_users",
        ], $repository->batch(1));
    }

    public function testDeletesMigrationRecord(): void
    {
        $repository = $this->repository();

        $repository->record("create_users", 1);
        $repository->record("create_posts", 1);
        $repository->delete("create_users");

        $this->assertSame(["create_posts"], $repository->applied());
    }

    public function testDeleteBeforeCreateIsIgnored(): void
    {
        $repository = $this->repository();

        $repository->delete("missing");

        $this->assertFalse($repository->exists());
    }

    public function testSupportsCustomTableName(): void
    {
        $connection = $this->connection();
        $repository = new MigrationRepository($connection, "atom_migrations");

        $repository->record("create_users", 1);

        $this->assertSame(1, (int) $connection->scalar("SELECT COUNT(*) FROM atom_migrations"));
    }

    public function testCanUseExplicitRepositoryDriver(): void
    {
        $connection = $this->connection();
        $repository = new MigrationRepository(
            $connection,
            "migrations",
            new SqliteMigrationDriver()
        );

        $repository->record("create_users", 1);

        $this->assertSame(["create_users"], $repository->applied());
    }

    public function testMigrationDriversEscapeCustomTableNames(): void
    {
        $mysql = new MySqlMigrationDriver();
        $this->assertStringContainsString('FROM `my``table`', $mysql->latestBatchSql('my`table'));
        $this->assertStringContainsString('applied_at DATETIME NOT NULL', $mysql->createTableSql('history'));

        foreach ([new SqliteMigrationDriver(), new PostgresMigrationDriver()] as $driver) {
            $this->assertStringContainsString('FROM "my""table"', $driver->latestBatchSql('my"table'));
        }
    }

    public function testPostgresRepositoryDriverSql(): void
    {
        $driver = new PostgresMigrationDriver();

        $this->assertStringContainsString("information_schema.tables", $driver->tableExistsSql());
        $this->assertStringContainsString("current_schema()", $driver->tableExistsSql());
        $this->assertSame('"migrations"', $driver->quoteIdentifier("migrations"));
        $this->assertSame('SELECT migration FROM "migrations" ORDER BY batch ASC, migration ASC', $driver->selectAppliedSql("migrations"));
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS "migrations"', $driver->createTableSql("migrations"));
        $this->assertStringContainsString("applied_at TIMESTAMP NOT NULL", $driver->createTableSql("migrations"));
    }

    private function repository(): MigrationRepository
    {
        return new MigrationRepository($this->connection());
    }

    private function connection(): Connection
    {
        return new Connection(SqliteDriver::memory());
    }
}
