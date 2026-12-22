<?php

declare(strict_types=1);

namespace Atom\Tests\Database;

use Atom\Database\Connection;
use Atom\Database\Driver\MySqlDriver;
use Atom\Database\Driver\PostgresDriver;
use Atom\Database\Driver\SqliteDriver;
use Atom\Sql\Query;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ConnectionTest extends TestCase
{
    public function testQuotesOneLiteralIdentifierWithoutOpeningAConnection(): void
    {
        $name = 'Order.Item`"';
        foreach ([Connection::sqlite(":memory:"), Connection::postgres("app"), Connection::firebird("app")] as $connection) {
            self::assertSame('"Order.Item`"""', $connection->quoteIdentifier($name));
        }
        self::assertSame('`Order.Item``"`', Connection::mysql("app")->quoteIdentifier($name));
    }

    public function testSqliteFactoryPreservesPathAndOptions(): void
    {
        $driver = Connection::sqlite("app.sqlite")->driver();
        self::assertInstanceOf(SqliteDriver::class, $driver);
        self::assertSame("sqlite:app.sqlite", $driver->dsn());

        $connection = Connection::sqlite(":memory:", [\PDO::ATTR_STRINGIFY_FETCHES => true]);
        self::assertSame("42", $connection->scalar("SELECT 42"));
    }

    public function testServerFactoriesUseDriverDefaults(): void
    {
        $mysql = Connection::mysql("app")->driver();
        self::assertInstanceOf(MySqlDriver::class, $mysql);
        self::assertSame("mysql:dbname=app;host=localhost;charset=utf8mb4", $mysql->dsn());

        $postgres = Connection::postgres("app")->driver();
        self::assertInstanceOf(PostgresDriver::class, $postgres);
        self::assertSame("pgsql:dbname=app;host=localhost", $postgres->dsn());
    }

    public function testServerFactoriesForwardConnectionSettings(): void
    {
        $options = [\PDO::ATTR_PERSISTENT => true];
        $mysql = Connection::mysql("app", "db", "user", "secret", 3307, "latin1", $options)->driver();
        $postgres = Connection::postgres("app", "db", "user", "secret", 5433, $options)->driver();

        self::assertSame("mysql:dbname=app;host=db;charset=latin1;port=3307", $mysql->dsn());
        self::assertSame("pgsql:dbname=app;host=db;port=5433", $postgres->dsn());
        foreach ([$mysql, $postgres] as $driver) {
            self::assertSame("user", $driver->username());
            self::assertSame("secret", $driver->password());
            self::assertSame($options, $driver->options());
        }
    }

    public function testRunsSqlQueriesEndToEnd(): void
    {
        $connection = new Connection(SqliteDriver::memory());
        $connection->pdo()->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, active INTEGER)");

        $inserted = $connection->execute(Query::insert("users")->values([
            "name" => "Edin",
            "active" => true,
        ]));

        $rows = $connection->all(
            Query::select("users")
                ->columns("id", "name")
                ->where("active", true)
        );

        $this->assertSame(1, $inserted);
        $this->assertSame([["id" => 1, "name" => "Edin"]], $rows);
    }

    public function testCanFetchFirstAndScalar(): void
    {
        $connection = new Connection(SqliteDriver::memory());
        $connection->pdo()->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)");
        $connection->execute(Query::insert("users")->values(["name" => "Edin"]));
        $connection->execute(Query::insert("users")->values(["name" => "Amar"]));

        $first = $connection->first(Query::select("users")->columns("name")->orderBy("id"));
        $count = $connection->scalar(Query::select("users")->count());

        $this->assertSame(["name" => "Edin"], $first);
        $this->assertSame(2, (int) $count);
    }

    public function testCanExecuteRawSqlWithParameters(): void
    {
        $connection = new Connection(SqliteDriver::memory());
        $connection->pdo()->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)");

        $connection->execute(
            "INSERT INTO users (name) VALUES (:name)",
            [":name" => "Edin"]
        );

        $this->assertSame(["name" => "Edin"], $connection->first(
            "SELECT name FROM users WHERE name = :name",
            [":name" => "Edin"]
        ));
        $this->assertSame("Edin", $connection->scalar(
            "SELECT name FROM users WHERE name = :name",
            [":name" => "Edin"]
        ));
    }

    public function testTransactionRollsBackOnFailure(): void
    {
        $connection = new Connection(SqliteDriver::memory());
        $connection->pdo()->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)");

        try {
            $connection->transaction(function (Connection $connection): void {
                $connection->execute(Query::insert("users")->values(["name" => "Edin"]));
                throw new RuntimeException("fail");
            });
        } catch (RuntimeException) {
        }

        $count = $connection->scalar(Query::select("users")->count());

        $this->assertSame(0, (int) $count);
    }
}
