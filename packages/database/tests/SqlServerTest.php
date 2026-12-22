<?php

declare(strict_types=1);

namespace Atom\Tests\Database;

use Atom\Database\Connection;
use Atom\Database\Driver\SqlServerDriver;
use Atom\Database\Migration\MigrationRepository;
use Atom\Database\Migration\Migrator;
use Atom\Sql\Query;
use PHPUnit\Framework\TestCase;

final class SqlServerTest extends TestCase
{
    public function testConnectionSettingsAndIdentifierQuoting(): void
    {
        $connection = Connection::sqlServer("catalog", "db", "app", "password", 1435);
        $driver = $connection->driver();
        self::assertInstanceOf(SqlServerDriver::class, $driver);
        self::assertSame("sqlsrv:Server=db,1435;Database=catalog", $driver->dsn());
        self::assertSame("[a.b]]c]", $connection->quoteIdentifier("a.b]c"));
    }

    public function testMigrationLifecycleOnSqlServer(): void
    {
        $host = getenv("ATOM_SQLSERVER_TEST_HOST");
        if (!$host) {
            self::markTestSkipped("Set ATOM_SQLSERVER_TEST_HOST to an instance where the test can create a disposable database.");
        }
        $connect = static fn(string $catalog) => Connection::sqlServer($catalog, $host,
            getenv("ATOM_SQLSERVER_TEST_USER") ?: null, getenv("ATOM_SQLSERVER_TEST_PASSWORD") ?: null);
        $admin = $connect("master");
        $name = "atom_test_" . bin2hex(random_bytes(10));
        $admin->execute("CREATE DATABASE [{$name}]");
        try {
            $connection = $connect($name);
            $driver = $connection->driver();
            $other = $connect($name);
            $locks = $driver->lockManager($connection);
            $lock = $locks->acquire("migrations");
            self::assertNotNull($lock);
            try {
                self::assertNull($driver->lockManager($other)->acquire("migrations"));
            } finally {
                $lock->release();
            }
            $history = new MigrationRepository($connection, "dbo.custom_history");
            $history->create();
            $history->record("test", 1);
            self::assertSame(["test"], $history->applied());

            $runner = Migrator::create($connection, __DIR__ . "/SqlServerFixtures");
            $inspector = $driver->schemaInspector($connection);
            $connection->pdo()->beginTransaction();
            self::assertSame(["M0001_create_articles"], $runner->run()->migrations);
            $connection->pdo()->rollBack();
            self::assertFalse($inspector->hasTable("dbo.articles"));
            self::assertSame(["M0001_create_articles"], $runner->run()->migrations);
            self::assertSame([], $runner->run()->migrations);
            self::assertSame(["id", "title", "status"], $inspector->columns("dbo.articles"));
            self::assertTrue($inspector->hasColumn("dbo.articles", "title"));
            $connection->execute(Query::insert("dbo.articles")->values(["title" => "Published", "status" => "published"]));
            $connection->execute(Query::insert("dbo.articles")->values(["title" => "Draft"]));
            $row = $connection->first(Query::select("dbo.articles")->columns("id", "title")->where("status", "published")->orderBy("id"));
            self::assertSame("Published", $row["title"]);
            self::assertSame(1, (int) $row["id"]);
            self::assertSame(["M0001_create_articles"], $runner->rollback()->migrations);
            self::assertFalse($inspector->hasTable("dbo.articles"));

            $runner->run();
            $connection->execute("CREATE SCHEMA other");
            $connection->execute("CREATE TABLE other.keep_me (id INT)");
            $driver->resetter()->reset($connection);
            self::assertFalse($inspector->hasTable("dbo.articles"));
            self::assertFalse($inspector->hasTable("migrations"));
            self::assertTrue($inspector->hasTable("other.keep_me"));
        } finally {
            $admin->execute("ALTER DATABASE [{$name}] SET SINGLE_USER WITH ROLLBACK IMMEDIATE");
            $admin->execute("DROP DATABASE [{$name}]");
        }
    }
}
