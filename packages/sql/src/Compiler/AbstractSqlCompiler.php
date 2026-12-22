<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

use Atom\Sql\AggregateQuery;
use Atom\Sql\Column;
use Atom\Sql\Command;
use Atom\Sql\Condition;
use Atom\Sql\CriteriaExpression;
use Atom\Sql\DeleteQuery;
use Atom\Sql\ExistsCondition;
use Atom\Sql\InSubqueryCondition;
use Atom\Sql\InsertQuery;
use Atom\Sql\Join;
use Atom\Sql\ScalarSubquery;
use Atom\Sql\SelectExpression;
use Atom\Sql\SelectQuery;
use Atom\Sql\Sort;
use Atom\Sql\SqlQueryInterface;
use Atom\Sql\SqlText;
use Atom\Sql\Table;
use Atom\Sql\UpdateQuery;
use Atom\Sql\UpsertQuery;
use Atom\Sql\WhereGroup;
use RuntimeException;

abstract class AbstractSqlCompiler implements QueryCompilerInterface
{
    protected const string IDENTIFIER_QUOTE = "`";
    protected const string SINGLE_ROW_FROM = "";
    protected const ?string UNBOUNDED_LIMIT = null;
    protected const ?string DELETE_LIMIT_ERROR = null;

    private ParameterBindings $bindings;

    public function compile(SqlQueryInterface $query): Command
    {
        $this->bindings = new ParameterBindings();
        try {
            $command = $this->compileQuery($query);
            return $this->bindings->restartIfNeeded() ? $this->compileQuery($query) : $command;
        } finally {
            unset($this->bindings);
        }
    }

    private function compileQuery(SqlQueryInterface $query): Command
    {
        return match (true) {
            $query instanceof SelectQuery => $this->compileSelect($query),
            $query instanceof AggregateQuery => $this->compileAggregateQuery($query),
            $query instanceof InsertQuery => $this->compileInsert($query),
            $query instanceof UpsertQuery => $this->compileUpsert($query),
            $query instanceof UpdateQuery => $this->compileUpdate($query),
            $query instanceof DeleteQuery => $this->compileDelete($query),
            default => throw new RuntimeException("Unsupported SQL query type."),
        };
    }

    private function compileAggregateQuery(AggregateQuery $query): Command
    {
        $aggregate = $this->compileSelectExpression($query->aggregate);
        $source = $this->compileSelect($query->source);

        return new Command("SELECT {$aggregate} FROM ({$source->sql}) AS page_rows", $source->parameters);
    }

    protected function compileSelect(SelectQuery $query): Command
    {
        $columns = $query->getColumns();
        $from = $query->getFrom();
        if ($from === null && ($columns === [] || $query->getJoins() !== []
            || array_any($columns, static fn($column) => $column instanceof Column))) {
            throw new RuntimeException("Select query must define a table.");
        }

        $sql = $this->selectPrefix($query) . $this->compileColumns($columns);
        $sql .= $from === null ? static::SINGLE_ROW_FROM : " FROM " . $this->compileTable($from);

        $sql .= $this->clause("", $this->compileJoins($query->getJoins()));
        $sql .= $this->clause("WHERE ", $this->compileWhere($query->getWhere()));
        $sql .= $this->clause("GROUP BY ", $this->compileGroupBy($query->getGroupBy()));
        $sql .= $this->clause("HAVING ", $this->compileWhere($query->getHaving()));
        $sql .= $this->clause("ORDER BY ", $this->compileOrderBy($query->getOrderBy()));
        $sql .= $this->selectPagination($query);

        return $this->boundCommand($sql);
    }

    protected function compileInsert(InsertQuery $query): Command
    {
        $table = $query->getTable();
        if ($table === null) {
            throw new RuntimeException("Insert query must define a table.");
        }

        $values = $query->getValues();
        if ($values === []) {
            if ($query->usesDefaultValues()) {
                return new Command("INSERT INTO " . $this->insertTarget($table) . $this->defaultValuesClause());
            }

            throw new RuntimeException("Insert query must define values.");
        }

        $columns = array_keys($values);
        $sql = "INSERT INTO " . $this->insertTarget($table);
        $sql .= " (" . implode(", ", array_map(fn(string $column) => $this->compileColumn(Column::from($column)), $columns)) . ")";
        $sql .= " VALUES " . $this->compileValueList(array_values($values));

        return $this->boundCommand($sql);
    }

    protected function defaultValuesClause(): string
    {
        return " DEFAULT VALUES";
    }

    protected function compileUpsert(UpsertQuery $query): Command
    {
        $columns = array_map($this->quoteIdentifier(...), $query->columns);
        $tuples = [];
        foreach ($query->rows as $row) {
            $values = array_map(static fn(string $column) => $row[$column], $query->columns);
            $tuples[] = $this->compileValueList($values);
        }

        $sql = "INSERT INTO " . $this->quoteIdentifier($query->table) . " (" . implode(", ", $columns) . ") VALUES " . implode(", ", $tuples);
        if ($query->update !== []) {
            $sql .= $this->compileUpsertConflict($query);
        }
        return $this->boundCommand($sql);
    }

    protected function compileUpsertConflict(UpsertQuery $query): string
    {
        $keys = array_map($this->quoteIdentifier(...), $query->uniqueBy);
        $assignments = [];
        foreach ($query->update as $column) {
            $name = $this->quoteIdentifier($column);
            $assignments[] = "{$name} = excluded.{$name}";
        }
        return " ON CONFLICT (" . implode(", ", $keys) . ") DO UPDATE SET " . implode(", ", $assignments);
    }

    protected function compileUpdate(UpdateQuery $query): Command
    {
        $table = $query->getTable();
        if ($table === null) {
            throw new RuntimeException("Update query must define a table.");
        }

        $values = $query->getValues();
        if ($values === []) {
            throw new RuntimeException("Update query must define values.");
        }

        $assignments = [];
        foreach ($values as $column => $value) {
            $assignments[] = $this->compileColumn(Column::from($column)) . " = " . $this->bind($value);
        }

        $sql = $this->updateTarget($table, implode(", ", $assignments));
        $sql .= $this->clause("WHERE ", $this->compileWhere($query->getWhere()));

        return $this->boundCommand($sql);
    }

    protected function compileDelete(DeleteQuery $query): Command
    {
        $table = $query->getTable();
        if ($table === null) {
            throw new RuntimeException("Delete query must define a table.");
        }

        $sql = "DELETE FROM " . $this->compileTable($table);
        $sql .= $this->clause("WHERE ", $this->compileWhere($query->getWhere()));

        $sql .= $this->compileDeleteLimit($query->getLimit());

        return $this->boundCommand($sql);
    }

    /**
     * @param array<int, Column|SelectExpression|ScalarSubquery> $columns
     */
    protected function compileColumns(array $columns): string
    {
        if ($columns === []) {
            return "*";
        }

        return implode(", ", array_map(
            fn(Column|SelectExpression|ScalarSubquery $column) => match (true) {
                $column instanceof ScalarSubquery => "(" . $this->compileSelect($column->query)->sql . ") " . $this->quoteIdentifier($column->alias),
                $column instanceof SelectExpression => $this->compileSelectExpression($column),
                $column->name === "*" && $column->alias === null => $column->table === null
                    ? "*"
                    : $this->quoteIdentifier($column->table) . ".*",
                default => $this->compileColumn($column),
            },
            $columns
        ));
    }

    protected function compileSelectExpression(SelectExpression $expression): string
    {
        $sql = $expression->aggregate ? $this->compileAggregateExpression($expression->expression) : $expression->expression;
        $sql = $this->bindings->fragment($sql, $expression->parameters);
        return $expression->alias === null ? $sql : $sql . " " . $this->quoteIdentifier($expression->alias);
    }

    protected function compileAggregateExpression(string $expression): string
    {
        if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\((.*)\)$/i', $expression, $matches)) {
            $function = strtoupper($matches[1]);
            $argument = trim($matches[2]);
            $argument = $argument === "*" ? "*" : $this->compileColumn(Column::from($argument));

            return "{$function}({$argument})";
        }

        return $this->quoteExpression($expression);
    }

    protected function compileTable(Table $table): string
    {
        $name = $this->quoteTableName($table->name);
        return $table->alias === null ? $name : $name . " " . $this->quoteIdentifier($table->alias);
    }

    protected function quoteTableName(string $name): string
    {
        return $this->quoteIdentifier($name);
    }

    protected function insertTarget(Table $table): string
    {
        return $this->compileTable($table);
    }

    protected function updateTarget(Table $table, string $assignments): string
    {
        return "UPDATE " . $this->compileTable($table) . " SET " . $assignments;
    }

    protected function compileColumn(Column $column): string
    {
        $name = $this->quoteIdentifier($column->name);
        if ($column->table !== null) {
            $name = $this->quoteIdentifier($column->table) . "." . $name;
        }

        return $column->alias === null ? $name : $name . " " . $this->quoteIdentifier($column->alias);
    }

    /**
     * @param Join[] $joins
     */
    protected function compileJoins(array $joins): string
    {
        return implode(" ", array_map(fn(Join $join) => $this->compileJoin($join), $joins));
    }

    protected function compileJoin(Join $join): string
    {
        $on = $this->compileWhere($join->getOn());
        if ($on === "") {
            throw new RuntimeException("Join must define at least one ON condition.");
        }

        return "{$join->type} " . $this->compileTable($join->table) . " ON " . $on;
    }

    /**
     * @param WhereGroup $group
     */
    protected function compileWhere(WhereGroup $group): string
    {
        $parts = [];

        foreach ($group->getItems() as $item) {
            if ($item instanceof WhereGroup) {
                $nested = $this->compileWhere($item);
                $compiled = $nested === "" ? "" : "({$nested})";
            } elseif ($item instanceof ExistsCondition) {
                $compiled = "EXISTS (" . $this->compileSelect($item->query)->sql . ")";
            } elseif ($item instanceof InSubqueryCondition) {
                $compiled = $this->compileColumn($item->column) . " IN (" . $this->compileSelect($item->query)->sql . ")";
            } elseif ($item instanceof CriteriaExpression) {
                $compiled = $this->compileCriteriaExpression($item);
            } else {
                $compiled = $this->compileCondition($item);
            }

            if ($compiled !== "") {
                $parts[] = ($parts === [] ? "" : " {$item->boolean} ") . $compiled;
            }
        }

        return implode("", $parts);
    }

    protected function compileCondition(Condition $condition): string
    {
        $column = $this->compileColumn($condition->column);
        $op = $condition->op;

        return match ($op->operator) {
            "IS NULL", "IS NOT NULL" => "{$column} {$op->operator}",
            "IN" => $op->value === [] ? "1 = 0" : "{$column} IN " . $this->compileValueList($op->value),
            "BETWEEN" => "{$column} BETWEEN {$this->bind($op->value)} AND {$this->bind($op->maxValue)}",
            "LIKE" => "{$column} LIKE {$this->bind($op->value)}" .
                ($op->escape === null ? "" : " ESCAPE {$this->bind($op->escape)}"),
            "ILIKE" => $this->compileIlike($column, $op->value),
            "=", "<>", ">=", "<=", ">", "<" => "{$column} {$op->operator} " .
                ($op->value instanceof Column ? $this->compileColumn($op->value) : $this->bind($op->value)),
            default => "{$column} {$op->operator} " . $this->bind($op->value),
        };
    }

    protected function compileIlike(string $column, mixed $value): string
    {
        throw new RuntimeException("ILIKE is only supported by the PostgreSQL compiler.");
    }

    protected function compileCriteriaExpression(CriteriaExpression $expression): string
    {
        return $this->quoteExpression($this->bindings->fragment($expression->expression, $expression->parameters));
    }

    private function clause(string $prefix, string $body): string
    {
        return $body === "" ? "" : " " . $prefix . $body;
    }

    /**
     * @param array<int, mixed> $values
     */
    protected function compileValueList(array $values): string
    {
        return "(" . implode(", ", array_map($this->bind(...), $values)) . ")";
    }

    /**
     * @param Sort[] $sorts
     */
    protected function compileOrderBy(array $sorts): string
    {
        $parts = [];
        foreach ($sorts as $sort) {
            $column = $sort->column instanceof Column ? $this->compileColumn($sort->column) : $sort->column;
            $column = $this->bindings->fragment($column, $sort->parameters);
            $parts[] = $column . " " . $sort->direction;
        }
        return implode(", ", $parts);
    }

    /**
     * @param Column[] $columns
     */
    protected function compileGroupBy(array $columns): string
    {
        return implode(", ", array_map(fn(Column $column) => $this->compileColumn($column), $columns));
    }

    protected function boundCommand(string $sql): Command
    {
        return $this->bindings->command($sql);
    }

    protected function bind(mixed $value): string
    {
        return $this->bindings->bind($value);
    }

    protected function selectPrefix(SelectQuery $query): string
    {
        return "SELECT ";
    }

    protected function selectPagination(SelectQuery $query): string
    {
        return $this->compileLimit($query->getLimit(), $query->getOffset());
    }

    protected function compileLimit(?int $limit, ?int $offset): string
    {
        if ($limit !== null && $offset !== null) {
            return " LIMIT {$offset}, {$limit}";
        }

        if ($limit !== null) {
            return " LIMIT {$limit}";
        }

        if ($offset !== null && static::UNBOUNDED_LIMIT !== null) {
            return " LIMIT " . static::UNBOUNDED_LIMIT . " OFFSET {$offset}";
        }

        return "";
    }

    protected function compileDeleteLimit(?int $limit): string
    {
        if ($limit !== null && static::DELETE_LIMIT_ERROR !== null) {
            throw new RuntimeException(static::DELETE_LIMIT_ERROR);
        }

        return $limit === null ? "" : " LIMIT {$limit}";
    }

    protected function quoteIdentifier(string $name): string
    {
        $quote = static::IDENTIFIER_QUOTE;
        return $quote . str_replace($quote, $quote . $quote, $name) . $quote;
    }

    protected function quoteExpression(string $expression): string
    {
        $keywords = [
            "AND" => true,
            "OR" => true,
            "NOT" => true,
            "IS" => true,
            "NULL" => true,
            "IN" => true,
            "LIKE" => true,
            "ILIKE" => true,
            "ESCAPE" => true,
            "BETWEEN" => true,
            "EXISTS" => true,
            "SELECT" => true,
            "FROM" => true,
            "WHERE" => true,
            "TRUE" => true,
            "FALSE" => true,
        ];

        return preg_replace_callback(
            SqlText::IDENTIFIER,
            function (array $matches) use ($keywords): string {
                $token = $matches[0];

                $upper = strtoupper($token);
                if (isset($keywords[$upper])) {
                    return $upper;
                }

                if (str_contains($token, ".")) {
                    return implode(".", array_map(fn(string $part) => $this->quoteIdentifier($part), explode(".", $token)));
                }

                return $this->quoteIdentifier($token);
            },
            $expression
        );
    }
}
