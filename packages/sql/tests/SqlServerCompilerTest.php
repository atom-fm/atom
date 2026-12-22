<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Sql;

use Atom\Sql\Compiler\SqlServerCompiler;
use Atom\Sql\Op;
use Atom\Sql\Query;
use Atom\Sql\SqlQueryInterface;
use PDO;
use PDOStatement;
use PHPUnit\Framework\TestCase;

final class SqlServerCompilerTest extends TestCase
{
    public function testQuotesSchemaTableColumnAndAliasesSeparately(): void
    {
        $compiler = new SqlServerCompiler();
        $query = Query::select("sales.order o")->columns("o.a]b value")->where("o.id", 7)->limit(1);
        $command = $compiler->compile($query);
        self::assertSame("SELECT TOP (1) [o].[a]]b] [value] FROM [sales].[order] [o] WHERE [o].[id] = :p1", $command->sql);
        self::assertSame([":p1" => 7], $command->parameters);
        self::assertSame("SELECT 1", $compiler->compile(Query::select()->scalarColumn("1"))->sql);
    }

    public function testPaginationWithAndWithoutAnOrder(): void
    {
        $compiler = new SqlServerCompiler();
        $query = Query::select("items")->offset(2);
        self::assertSame("SELECT * FROM [items] ORDER BY (SELECT NULL) OFFSET 2 ROWS", $compiler->compile($query)->sql);
        self::assertSame("SELECT * FROM [items] ORDER BY [id] ASC OFFSET 2 ROWS FETCH NEXT 3 ROWS ONLY",
            $compiler->compile($query->orderBy("id")->limit(3))->sql);
        self::assertSame("SELECT TOP (0) * FROM [items] ORDER BY [id] ASC", $compiler->compile($query->limit(0))->sql);
    }

    public function testWritesAndPaginationOnSqlServer(): void
    {
        $dsn = getenv("ATOM_SQLSERVER_TEST_DSN");
        if (!$dsn) {
            self::markTestSkipped("Set ATOM_SQLSERVER_TEST_DSN to run against SQL Server.");
        }
        $pdo = new PDO($dsn, getenv("ATOM_SQLSERVER_TEST_USER") ?: null, getenv("ATOM_SQLSERVER_TEST_PASSWORD") ?: null);
        $compiler = new SqlServerCompiler();
        $run = static function (SqlQueryInterface $query) use ($pdo, $compiler): PDOStatement {
            $command = $compiler->compile($query);
            $statement = $pdo->prepare($command->sql);
            $statement->execute($command->parameters);
            return $statement;
        };
        $pdo->exec("CREATE TABLE #stock (id INT PRIMARY KEY, label NVARCHAR(60), note NVARCHAR(60))");
        $run(Query::insert("#stock")->values(["id" => 1, "label" => "old", "note" => "keep"]))->closeCursor();
        $run(Query::upsert("#stock", [
            ["id" => 1, "label" => "A[b]", "note" => "ignored"],
            ["note" => null, "id" => 2, "label" => "Ab"],
        ], "id", ["label"]))->closeCursor();
        $run(Query::upsert("#stock", [["id" => 3], ["id" => 4]], "id", []))->closeCursor();
        self::assertSame([["label" => "A[b]", "note" => "keep"]],
            $run(Query::select("#stock")->columns("label", "note")->where("label", Op::contains("[b]")))->fetchAll(PDO::FETCH_ASSOC));
        self::assertSame("Ab", $run(Query::select("#stock")->columns("label")->orderBy("id")->offset(1)->limit(1))->fetchColumn());
        self::assertSame([], $run(Query::select("#stock")->limit(0)->offset(2))->fetchAll());
        $run(Query::update("#stock s")->set(["note" => "updated"])->where("s.id", 2))->closeCursor();
        self::assertSame("updated", $run(Query::select("#stock")->columns("note")->where("id", 2))->fetchColumn());
        $run(Query::delete("#stock s")->where("s.id", Op::gte(3))->limit(1))->closeCursor();
        self::assertSame(3, (int) $run(Query::select("#stock")->count())->fetchColumn());
        $ordered = Query::select("#stock")->columns("id")->where("id", 1)->orderBy("id");
        self::assertSame(1, (int) $run(Query::select()->subqueryColumn($ordered, "first_id"))->fetchColumn());

        $pdo->exec("CREATE TABLE #labels (code INT NULL UNIQUE, label NVARCHAR(60) DEFAULT 'original')");
        $run(Query::insert("#labels")->defaultValues())->closeCursor();
        $run(Query::upsert("#labels", ["code" => null, "label" => "replacement"], "code", ["label"]))->closeCursor();
        self::assertSame(["replacement"], $run(Query::select("#labels")->columns("label"))->fetchAll(PDO::FETCH_COLUMN));
    }
}
