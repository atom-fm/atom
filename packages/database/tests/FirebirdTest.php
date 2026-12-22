<?php

declare(strict_types=1);

namespace Atom\Tests\Database;

use Atom\Database\Connection;
use Atom\Database\Driver\FirebirdDriver;
use Atom\Database\Migration\Migrator;
use Atom\Database\Schema\Compiler\FirebirdSchemaCompiler;
use Atom\Database\Schema\Schema;
use Atom\Database\Schema\Table;
use Atom\Sql\Query;
use PHPUnit\Framework\TestCase;

final class FirebirdTest extends TestCase
{
    public function testServerAndEmbeddedConnectionStrings(): void
    {
        self::assertSame("firebird:dbname=localhost/3051:articles;charset=UTF8;dialect=3",
            (new FirebirdDriver("articles", port: 3051))->dsn());
        self::assertSame("firebird:dbname=/tmp/example.fdb;charset=UTF8;dialect=3",
            (new FirebirdDriver("/tmp/example.fdb", host: null))->dsn());
    }

    public function testAlterAddsNamedCompositeKeyBeforeForeignKeyInSameBatch(): void
    {
        $schema = new Schema();
        $schema->batch(static function (Schema $batch): void {
            $batch->table("articles", static fn(Table $table) => $table->unique(["site", "slug"], "article_key"));
            $batch->table("links", static fn(Table $table) => $table->foreignKey(["site", "slug"], "articles", ["site", "slug"]));
        });
        self::assertSame([
            'ALTER TABLE "articles" ADD CONSTRAINT "article_key" UNIQUE ("site", "slug")',
            'ALTER TABLE "links" ADD FOREIGN KEY ("site", "slug") REFERENCES "articles" ("site", "slug")',
        ], (new FirebirdSchemaCompiler())->compile($schema)->sql());
    }

    public function testMigrationAndLowercaseQueryOnFirebird(): void
    {
        $path = getenv("ATOM_FIREBIRD_TEST_FILE");
        if (!$path) {
            self::markTestSkipped("Set ATOM_FIREBIRD_TEST_FILE to an empty Firebird test database.");
        }
        $connect = static fn() => Connection::firebird($path, host: getenv("ATOM_FIREBIRD_TEST_HOST") ?: null,
            username: getenv("ATOM_FIREBIRD_TEST_USER") ?: "SYSDBA", password: getenv("ATOM_FIREBIRD_TEST_PASSWORD") ?: null);
        $connection = $connect();
        $driver = $connection->driver();
        $inspector = $driver->schemaInspector($connection);
        self::assertFalse($inspector->hasTable("articles"));
        self::assertFalse($inspector->hasTable("citations"));
        self::assertFalse($inspector->hasTable("migrations"));
        $other = $connect();
        $lock = $driver->lockManager($connection)->acquire("migrations");
        self::assertNotNull($lock);
        try {
            self::assertNull($other->driver()->lockManager($other)->acquire("migrations"));
        } finally {
            $lock->release();
        }

        $migrator = Migrator::create($connection, __DIR__ . "/FirebirdFixtures");
        self::assertSame(["M0001_create_articles"], $migrator->run()->migrations);
        self::assertSame([], $migrator->run()->migrations);
        self::assertSame(["id", "title", "status"], $inspector->columns("articles"));
        $connection->execute(Query::insert("articles")->values(["title" => "First article", "status" => "published"]));
        $connection->execute(Query::insert("articles")->values(["title" => "Draft"]));
        $connection->execute(Query::insert("citations")->values(["article_title" => "First article"]));
        try {
            $connection->execute(Query::insert("citations")->values(["article_title" => "Missing article"]));
            self::fail("Expected the foreign key to reject an unknown article.");
        } catch (\PDOException $error) {
            self::assertSame(-530, $error->errorInfo[1]);
        }
        $row = $connection->first(Query::select("articles")->columns("id", "title")->where("status", "published")->orderBy("id"));
        self::assertSame(["id" => 1, "title" => "First article"], $row);
        self::assertSame(["M0001_create_articles"], $migrator->rollback()->migrations);
        self::assertFalse($inspector->hasTable("articles"));
        $connection->execute('DROP TABLE "migrations"');
    }
}
