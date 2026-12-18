<?php

declare(strict_types=1);

namespace Atom\Orm;

use Atom\Sql\AggregateQuery;
use Atom\Sql\Column;
use Atom\Sql\SelectExpression;
use Atom\Sql\SelectQuery;

/** @internal Build aggregates without modifying the source query. */
final class SelectAggregates
{
    public static function count(SelectQuery $source, bool $forPagination = false): SelectQuery|AggregateQuery
    {
        $query = (clone $source)->clearOrderBy();
        if ($forPagination) {
            $query->limit(null)->offset(null);
        }

        if (!self::hasGroupedResults($query) && ($forPagination || self::hasPlainColumns($query))) {
            $query->clearColumns();
            if ($query->getLimit() === null && $query->getOffset() === null) {
                return $query->count();
            }
            $query->scalarColumn("1", "counted_row");
        }

        return new AggregateQuery($query, SelectExpression::count());
    }

    /** @param 'count'|'max'|'sum' $function */
    public static function column(SelectQuery $source, string $function, string $column): SelectQuery|AggregateQuery
    {
        $query = clone $source;
        $sliced = $query->getLimit() !== null || $query->getOffset() !== null;
        if (!$sliced) {
            $query->clearOrderBy();
        }

        $columns = $query->getColumns();
        $alias = array_any($columns, static fn ($item) => $item->alias === $column);
        if (!$sliced && !$alias && !self::hasGroupedResults($query)) {
            return $query->clearColumns()->$function($column);
        }

        // Keep aliases referenced by ORDER BY and HAVING inside the derived table.
        if (!$alias) {
            if (self::hasPlainColumns($query)) {
                $query->clearColumns();
            }
            $target = "aggregate_value";
            while (array_any($query->getColumns(), static fn ($item) =>
                strcasecmp($item->alias ?? ($item instanceof Column ? $item->name : ""), $target) === 0
            )) {
                $target .= "_";
            }
            $query->columns($column . " " . $target);
            $column = $target;
        }

        return new AggregateQuery($query, SelectExpression::$function($column));
    }

    private static function hasGroupedResults(SelectQuery $query): bool
    {
        return $query->getGroupBy() !== []
            || !$query->getHaving()->isEmpty()
            || array_any($query->getColumns(), static fn ($column) => $column instanceof SelectExpression && $column->aggregate);
    }

    private static function hasPlainColumns(SelectQuery $query): bool
    {
        return array_all($query->getColumns(), static fn ($column) => $column instanceof Column && $column->alias === null);
    }
}
