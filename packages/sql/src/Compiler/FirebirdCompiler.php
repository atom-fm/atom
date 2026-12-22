<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

use Atom\Sql\Command;
use Atom\Sql\UpsertQuery;

final class FirebirdCompiler extends AbstractSqlCompiler
{
    protected const string IDENTIFIER_QUOTE = '"';
    protected const string SINGLE_ROW_FROM = ' FROM RDB$DATABASE';

    protected function compileLimit(?int $limit, ?int $offset): string
    {
        return ($offset === null ? "" : " OFFSET {$offset} ROWS")
            . ($limit === null ? "" : " FETCH NEXT {$limit} ROWS ONLY");
    }

    protected function compileDeleteLimit(?int $limit): string
    {
        return $limit === null ? "" : " ROWS {$limit}";
    }

    protected function compileUpsert(UpsertQuery $query): Command
    {
        $table = $this->quoteIdentifier($query->table);
        $columns = array_map($this->quoteIdentifier(...), $query->columns);
        $columnList = implode(", ", $columns);
        $rows = [];
        foreach ($query->rows as $row) {
            $values = [];
            foreach ($query->columns as $index => $name) {
                // Give each source parameter its destination type, including when its value is NULL.
                $values[] = "CAST(" . $this->bind($row[$name]) . " AS TYPE OF COLUMN {$table}.{$columns[$index]})";
            }
            $rows[] = "SELECT " . implode(", ", $values) . self::SINGLE_ROW_FROM;
        }
        $source = implode(" UNION ALL ", $rows);
        if ($query->update === []) {
            return $this->boundCommand("INSERT INTO {$table} ({$columnList}) {$source}");
        }

        $matches = [];
        foreach ($query->uniqueBy as $name) {
            $column = $this->quoteIdentifier($name);
            $matches[] = "dst.{$column} = src.{$column}";
        }
        $assignments = [];
        foreach ($query->update as $name) {
            $column = $this->quoteIdentifier($name);
            $assignments[] = "{$column} = src.{$column}";
        }
        $incoming = implode(", ", array_map(static fn(string $column) => "src.{$column}", $columns));
        $sql = "MERGE INTO {$table} dst USING ({$source}) src ({$columnList}) ON " . implode(" AND ", $matches)
            . " WHEN MATCHED THEN UPDATE SET " . implode(", ", $assignments)
            . " WHEN NOT MATCHED THEN INSERT ({$columnList}) VALUES ({$incoming})";

        return $this->boundCommand($sql);
    }
}
