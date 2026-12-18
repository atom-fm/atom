<?php

declare(strict_types=1);

namespace Atom\Tests\Database\Sql;

use Atom\Sql\Compiler\MySqlCompiler;
use Atom\Sql\Compiler\PostgresCompiler;
use Atom\Sql\Compiler\SqliteCompiler;
use Atom\Sql\Op;
use Atom\Sql\Query;
use Atom\Sql\UpsertQuery;
use PHPUnit\Framework\TestCase;

final class MutationQueryCompilerTest extends TestCase
{
    public function testClonedWritesHaveIndependentFilters(): void
    {
        $compiler = new MySqlCompiler();
        foreach ([Query::update("users")->set(["active" => false]), Query::delete("users")] as $query) {
            $query->where("team_id", 7);
            $before = $compiler->compile($query);
            $copy = clone $query;
            $copy->orWhere("id", 42);
            self::assertEquals($before, $compiler->compile($query));
            $copyBefore = $compiler->compile($copy);
            $query->whereExp("active = :flag", ["flag" => true]);
            self::assertEquals($copyBefore, $compiler->compile($copy));
        }
    }

    public function testCompilesInsertQuery(): void
    {
        $query = Query::insert("users")
            ->values([
                "name" => "Edin",
                "age" => 35,
            ]);

        $command = (new MySqlCompiler())->compile($query);

        $this->assertSame("INSERT INTO `users` (`name`, `age`) VALUES (:p1, :p2)", $command->sql);
        $this->assertSame([":p1" => "Edin", ":p2" => 35], $command->parameters);
    }

    public function testUpsertFactoryPreservesSingleRowDefaults(): void
    {
        $values = ["code" => "A", "units" => 7];
        $query = Query::upsert("stock", $values, uniqueBy: "code");

        self::assertEquals(new UpsertQuery("stock", $values, "code"), $query);
        self::assertSame(["code", "units"], $query->update);
    }

    public function testCompilesBatchUpsertWithDriverSpecificConflictHandling(): void
    {
        $query = Query::upsert("stock", [
            ["variant" => 1, "location" => "A", "units" => 7],
            ["location" => "B", "units" => 9, "variant" => 1],
        ], ["variant", "location"], ["units"]);
        $bindings = [":p1" => 1, ":p2" => "A", ":p3" => 7, ":p4" => 1, ":p5" => "B", ":p6" => 9];

        $postgres = (new PostgresCompiler())->compile($query);
        $this->assertSame('INSERT INTO "stock" ("variant", "location", "units") VALUES (:p1, :p2, :p3), (:p4, :p5, :p6) ON CONFLICT ("variant", "location") DO UPDATE SET "units" = excluded."units"', $postgres->sql);
        $this->assertSame($bindings, $postgres->parameters);
        $this->assertEquals($postgres, (new SqliteCompiler())->compile($query));

        $mysql = (new MySqlCompiler())->compile($query);
        $this->assertSame("INSERT INTO `stock` (`variant`, `location`, `units`) VALUES (:p1, :p2, :p3), (:p4, :p5, :p6) ON DUPLICATE KEY UPDATE `units` = VALUES(`units`)", $mysql->sql);
        $this->assertSame($bindings, $mysql->parameters);
    }

    public function testCompilesUpdateQuery(): void
    {
        $query = Query::update("users")
            ->set([
                "name" => "Edin",
                "age" => 36,
            ])
            ->where("id", 2);

        $command = (new MySqlCompiler())->compile($query);

        $this->assertSame("UPDATE `users` SET `name` = :p1, `age` = :p2 WHERE `id` = :p3", $command->sql);
        $this->assertSame([":p1" => "Edin", ":p2" => 36, ":p3" => 2], $command->parameters);
    }

    public function testCompilesDeleteQuery(): void
    {
        $query = Query::delete("users")
            ->where("id", Op::gte(10))
            ->limit(1);

        $command = (new MySqlCompiler())->compile($query);

        $this->assertSame("DELETE FROM `users` WHERE `id` >= :p1 LIMIT 1", $command->sql);
        $this->assertSame([":p1" => 10], $command->parameters);
    }
}
