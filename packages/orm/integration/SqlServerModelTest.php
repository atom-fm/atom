<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Integration;

use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;
use Atom\Orm\Db;
use Atom\Orm\Exception\UniqueViolationException;
use Atom\Orm\Model;
use Atom\Orm\PdoConnection;
use Atom\Sql\Compiler\SqlServerCompiler;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class SqlServerModelTest extends TestCase
{
    public function testModelLifecycleAndConstraintErrors(): void
    {
        $host = getenv("ATOM_SQLSERVER_TEST_HOST");
        if (!$host) {
            self::markTestSkipped("Set ATOM_SQLSERVER_TEST_HOST to an instance where the test can create a database.");
        }
        $pdo = new PDO("sqlsrv:Server={$host};Database=master", getenv("ATOM_SQLSERVER_TEST_USER") ?: null,
            getenv("ATOM_SQLSERVER_TEST_PASSWORD") ?: null);
        $db = new Db(new PdoConnection($pdo, new SqlServerCompiler()));
        $catalog = "atom_orm_test_" . bin2hex(random_bytes(10));
        $db->execute("CREATE DATABASE [{$catalog}]");
        try {
            $db->execute("USE [{$catalog}]");
            $db->execute("CREATE TABLE atom_orm_fixture (articleId INT IDENTITY PRIMARY KEY, title NVARCHAR(80) NOT NULL UNIQUE)");
            $db->execute("CREATE TABLE audit_fixture (id INT IDENTITY(100,1) PRIMARY KEY)");
            $db->execute("CREATE TRIGGER log_insert ON atom_orm_fixture AFTER INSERT AS
                BEGIN SET NOCOUNT ON; INSERT INTO audit_fixture DEFAULT VALUES; END");
            SqlServerArticle::useConnection($db);
            $article = new SqlServerArticle();
            $article->title = "First";
            self::assertSame(1, $article->save());
            self::assertSame(1, $article->id);
            self::assertSame(100, (int) $db->scalar("SELECT id FROM audit_fixture"));
            $audit = new SqlServerAudit();
            self::assertSame(1, $db->save($audit));
            self::assertSame(101, $audit->id);
            $matching = SqlServerArticle::query()->where("title", "First");
            $missing = SqlServerArticle::query()->where("title", "Missing");
            self::assertTrue($matching->exists());
            self::assertFalse($missing->exists());
            self::assertSame(["found" => 1, "missing" => 0], $db->counts(["found" => $matching, "missing" => $missing]));
            $loaded = SqlServerArticle::find($article->id);
            self::assertNotNull($loaded);
            self::assertSame("First", $loaded->title);
            $loaded->title = "Updated";
            self::assertSame(1, $loaded->save());
            self::assertSame("Updated", SqlServerArticle::find($article->id)?->title);

            $duplicate = new SqlServerArticle();
            $duplicate->title = "Updated";
            try {
                $duplicate->save();
                self::fail("Expected a duplicate-key exception.");
            } catch (UniqueViolationException $e) {
                self::assertInstanceOf(PDOException::class, $e->getPrevious());
                self::assertNull($duplicate->id);
            }
            try {
                $db->execute('INSERT INTO "atom_orm_fixture" ("title") VALUES (NULL)');
                self::fail("Expected a non-null constraint violation.");
            } catch (PDOException $e) {
                self::assertNotInstanceOf(UniqueViolationException::class, $e);
            }
            self::assertSame(1, $loaded->delete());
            self::assertNull(SqlServerArticle::find($article->id));
        } finally {
            SqlServerArticle::useConnection(null);
            $db->execute("USE master");
            $db->execute("DROP DATABASE [{$catalog}]");
        }
    }
}

#[Table("atom_orm_fixture")]
final class SqlServerArticle extends Model
{
    #[PrimaryKey("articleId")]
    public ?int $id = null;

    #[Column]
    public string $title;
}

#[Table("audit_fixture")]
final class SqlServerAudit
{
    #[PrimaryKey]
    public ?int $id = null;
}
