<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

use Atom\Sql\Command;
use Atom\Sql\Condition;
use Atom\Sql\DeleteQuery;
use Atom\Sql\SelectQuery;
use Atom\Sql\Table;
use Atom\Sql\UpsertQuery;
use RuntimeException;

final class SqlServerCompiler extends AbstractSqlCompiler
{
    protected function quoteIdentifier(string $name): string
    {
        return "[" . str_replace("]", "]]", $name) . "]";
    }

    protected function quoteTableName(string $name): string
    {
        return implode(".", array_map($this->quoteIdentifier(...), explode(".", $name)));
    }

    protected function selectPrefix(SelectQuery $query): string
    {
        $limit = $query->getLimit();
        if ($limit !== null && ($query->getOffset() === null || $limit === 0)) {
            return "SELECT TOP ({$limit}) ";
        }
        return "SELECT ";
    }

    protected function selectPagination(SelectQuery $query): string
    {
        $offset = $query->getOffset();
        $limit = $query->getLimit();
        if ($offset === null) {
            // SQL Server requires TOP or OFFSET on ordered selects used as subqueries.
            return $limit === null && $query->getOrderBy() !== [] ? " OFFSET 0 ROWS" : "";
        }
        if ($limit === 0) {
            return "";
        }
        $order = $query->getOrderBy() === [] ? " ORDER BY (SELECT NULL)" : "";
        return "{$order} OFFSET {$offset} ROWS" . ($limit === null ? "" : " FETCH NEXT {$limit} ROWS ONLY");
    }

    protected function insertTarget(Table $table): string
    {
        return $this->quoteTableName($table->name);
    }

    protected function updateTarget(Table $table, string $assignments): string
    {
        if ($table->alias === null) {
            return parent::updateTarget($table, $assignments);
        }
        return "UPDATE " . $this->quoteIdentifier($table->alias) . " SET {$assignments} FROM " . $this->compileTable($table);
    }

    protected function compileDelete(DeleteQuery $query): Command
    {
        $table = $query->getTable() ?? throw new RuntimeException("Delete query must define a table.");
        $limit = $query->getLimit();
        $sql = $limit === null ? "DELETE" : "DELETE TOP ({$limit})";
        if ($table->alias !== null) {
            $sql .= " " . $this->quoteIdentifier($table->alias);
        }
        $sql .= " FROM " . $this->compileTable($table);
        $where = $this->compileWhere($query->getWhere());
        return $this->boundCommand($sql . ($where === "" ? "" : " WHERE {$where}"));
    }

    protected function compileCondition(Condition $condition): string
    {
        $op = $condition->op;
        if ($op->operator === "LIKE" && $op->escape !== null) {
            // SQL Server also treats an opening bracket as a LIKE pattern delimiter.
            $pattern = str_replace("[", $op->escape . "[", $op->value);
            return $this->compileColumn($condition->column) . " LIKE " . $this->bind($pattern) . " ESCAPE " . $this->bind($op->escape);
        }
        return parent::compileCondition($condition);
    }

    protected function compileUpsert(UpsertQuery $query): Command
    {
        $target = $this->quoteTableName($query->table);
        $columns = array_map($this->quoteIdentifier(...), $query->columns);
        $names = implode(", ", $columns);
        $rows = [];
        foreach ($query->rows as $row) {
            $rows[] = $this->compileValueList(array_map(static fn(string $name) => $row[$name], $query->columns));
        }
        $values = "VALUES " . implode(", ", $rows);
        if ($query->update === []) {
            return $this->boundCommand("INSERT INTO {$target} ({$names}) {$values}");
        }

        $matches = [];
        foreach ($query->uniqueBy as $key) {
            $column = $this->quoteIdentifier($key);
            $matches[] = "(dst.{$column} = src.{$column} OR (dst.{$column} IS NULL AND src.{$column} IS NULL))";
        }
        $assignments = [];
        foreach ($query->update as $name) {
            $column = $this->quoteIdentifier($name);
            $assignments[] = "{$column} = src.{$column}";
        }
        $incoming = implode(", ", array_map(static fn(string $column) => "src.{$column}", $columns));
        return $this->boundCommand("MERGE INTO {$target} WITH (HOLDLOCK) AS dst USING ({$values}) AS src ({$names})"
            . " ON " . implode(" AND ", $matches) . " WHEN MATCHED THEN UPDATE SET " . implode(", ", $assignments)
            . " WHEN NOT MATCHED THEN INSERT ({$names}) VALUES ({$incoming});");
    }
}
