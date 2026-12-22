<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Sql;

use Atom\Sql\Compiler\FirebirdCompiler;
use Atom\Sql\Compiler\MySqlCompiler;
use Atom\Sql\Compiler\PostgresCompiler;
use Atom\Sql\Compiler\SqliteCompiler;
use Atom\Sql\Query;
use PHPUnit\Framework\TestCase;

final class FirebirdCompilerTest extends TestCase
{
    public function testExpressionSelectUsesTheDialectsSingleRowSource(): void
    {
        $query = Query::select()->scalarColumn("1");
        foreach ([new MySqlCompiler(), new PostgresCompiler(), new SqliteCompiler()] as $compiler) {
            self::assertSame("SELECT 1", $compiler->compile($query)->sql);
        }
        $firebird = new FirebirdCompiler();
        self::assertSame('SELECT 1 FROM RDB$DATABASE', $firebird->compile($query)->sql);
        $query->subqueryColumn(Query::select("articles")->count()->where("status", "published"), "articles_count");
        $command = $firebird->compile($query);
        self::assertSame('SELECT 1, (SELECT COUNT(*) FROM "articles" WHERE "status" = :p1) "articles_count" FROM RDB$DATABASE', $command->sql);
        self::assertSame([":p1" => "published"], $command->parameters);
    }

    public function testPaginationPreservesIdentifierCaseAndZeroLimit(): void
    {
        $compiler = new FirebirdCompiler();
        $query = Query::select("STOCK s")->columns("s.CODE")->orderBy("s.CODE");
        $base = 'SELECT "s"."CODE" FROM "STOCK" "s" ORDER BY "s"."CODE" ASC';

        self::assertSame($base, $compiler->compile($query)->sql);
        self::assertSame($base . " OFFSET 7 ROWS", $compiler->compile($query->offset(7))->sql);
        self::assertSame($base . " OFFSET 7 ROWS FETCH NEXT 2 ROWS ONLY", $compiler->compile($query->limit(2))->sql);
        self::assertSame($base . " FETCH NEXT 0 ROWS ONLY", $compiler->compile($query->offset(null)->limit(0))->sql);
    }

    public function testLimitedDeleteKeepsPredicateBindings(): void
    {
        $command = (new FirebirdCompiler())->compile(Query::delete("stock")->where("units", 0)->limit(3));
        self::assertSame('DELETE FROM "stock" WHERE "units" = :p1 ROWS 3', $command->sql);
        self::assertSame([":p1" => 0], $command->parameters);
    }

    public function testMergeMatchesCompositeKeyAndUpdatesOnlyRequestedColumns(): void
    {
        $query = Query::upsert("stock", [
            ["sku" => "A", "site" => 1, "units" => null],
            ["units" => 7, "site" => 2, "sku" => "A"],
        ], ["sku", "site"], ["units"]);
        $command = (new FirebirdCompiler())->compile($query);
        self::assertSame(
            'MERGE INTO "stock" dst USING ('
            . 'SELECT CAST(:p1 AS TYPE OF COLUMN "stock"."sku"), CAST(:p2 AS TYPE OF COLUMN "stock"."site"), CAST(:p3 AS TYPE OF COLUMN "stock"."units") FROM RDB$DATABASE UNION ALL '
            . 'SELECT CAST(:p4 AS TYPE OF COLUMN "stock"."sku"), CAST(:p5 AS TYPE OF COLUMN "stock"."site"), CAST(:p6 AS TYPE OF COLUMN "stock"."units") FROM RDB$DATABASE'
            . ') src ("sku", "site", "units") ON dst."sku" = src."sku" AND dst."site" = src."site"'
            . ' WHEN MATCHED THEN UPDATE SET "units" = src."units"'
            . ' WHEN NOT MATCHED THEN INSERT ("sku", "site", "units") VALUES (src."sku", src."site", src."units")',
            $command->sql
        );
        self::assertSame([":p1" => "A", ":p2" => 1, ":p3" => null, ":p4" => "A", ":p5" => 2, ":p6" => 7], $command->parameters);
    }

    public function testEmptyUpdateListCompilesToPlainInsert(): void
    {
        $command = (new FirebirdCompiler())->compile(Query::upsert("stock", [["id" => 1], ["id" => 2]], "id", []));
        self::assertSame(
            'INSERT INTO "stock" ("id") SELECT CAST(:p1 AS TYPE OF COLUMN "stock"."id") FROM RDB$DATABASE'
            . ' UNION ALL SELECT CAST(:p2 AS TYPE OF COLUMN "stock"."id") FROM RDB$DATABASE',
            $command->sql
        );
    }
}
