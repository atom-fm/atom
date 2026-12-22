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
use Atom\Sql\Compiler\FirebirdCompiler;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class FirebirdModelTest extends TestCase
{
    public function testModelLifecycleAndConstraintErrors(): void
    {
        $dsn = getenv("ATOM_FIREBIRD_TEST_DSN");
        if (!$dsn) {
            self::markTestSkipped("Set ATOM_FIREBIRD_TEST_DSN to a disposable Firebird database.");
        }
        $pdo = new PDO($dsn, getenv("ATOM_FIREBIRD_TEST_USER") ?: "SYSDBA", getenv("ATOM_FIREBIRD_TEST_PASSWORD") ?: null);
        $db = new Db(new PdoConnection($pdo, new FirebirdCompiler()));
        $db->execute('CREATE TABLE "atom_orm_fixture" ("articleId" INTEGER GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            "title" VARCHAR(80) NOT NULL UNIQUE)');
        FirebirdArticle::useConnection($db);
        try {
            $article = new FirebirdArticle();
            $article->title = "First";
            self::assertSame(1, $article->save());
            self::assertSame(1, $article->id);
            $matching = FirebirdArticle::query()->where("title", "First");
            $missing = FirebirdArticle::query()->where("title", "Missing");
            self::assertTrue($matching->exists());
            self::assertFalse($missing->exists());
            self::assertSame(["found" => 1, "missing" => 0], $db->counts(["found" => $matching, "missing" => $missing]));
            $loaded = FirebirdArticle::find($article->id);
            self::assertNotNull($loaded);
            self::assertSame("First", $loaded->title);
            $loaded->title = "Updated";
            self::assertSame(1, $loaded->save());
            self::assertSame("Updated", FirebirdArticle::find($article->id)?->title);

            $duplicate = new FirebirdArticle();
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
            self::assertNull(FirebirdArticle::find($article->id));
        } finally {
            FirebirdArticle::useConnection(null);
            $db->execute('DROP TABLE "atom_orm_fixture"');
        }
    }
}

#[Table("atom_orm_fixture")]
final class FirebirdArticle extends Model
{
    #[PrimaryKey("articleId")]
    public ?int $id = null;

    #[Column]
    public string $title;
}
