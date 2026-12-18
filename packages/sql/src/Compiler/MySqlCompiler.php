<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

use Atom\Sql\UpsertQuery;

class MySqlCompiler extends AbstractSqlCompiler
{
    // MySQL uses the maximum unsigned BIGINT for an offset without a limit.
    protected const ?string UNBOUNDED_LIMIT = "18446744073709551615";

    protected function defaultValuesClause(): string
    {
        return " () VALUES ()";
    }

    protected function compileUpsertConflict(UpsertQuery $query): string
    {
        $assignments = [];
        foreach ($query->update as $column) {
            $name = $this->quoteIdentifier($column);
            $assignments[] = "{$name} = VALUES({$name})";
        }
        return " ON DUPLICATE KEY UPDATE " . implode(", ", $assignments);
    }
}
