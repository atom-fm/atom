<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Compiler;

use Atom\Database\Driver\SqlServerIdentifiers;
use Atom\Database\Schema\ColumnDefinition;
use Atom\Sql\Command;

final class SqlServerSchemaCompiler extends AbstractSchemaCompiler
{
    protected const string ADD_COLUMN = " ADD ";
    protected const bool UNIQUE_AS_CONSTRAINT = true;

    protected function tableName(string $name): string
    {
        return SqlServerIdentifiers::table($name);
    }

    protected function compileColumn(ColumnDefinition $column, bool $creatingTable): string
    {
        $sql = $this->name($column->name) . " " . $this->columnType($column);
        if ($column->autoIncrement) {
            $sql .= " " . $this->autoIncrement();
        }
        $sql .= $column->nullable && !$column->primary ? " NULL" : " NOT NULL";
        if ($column->default !== null) {
            $sql .= " DEFAULT " . $this->literal($column->default);
        }
        return $sql . ($column->primary ? " PRIMARY KEY" : "");
    }

    protected function literal(mixed $value): string
    {
        return (is_string($value) ? "N" : "") . parent::literal($value);
    }

    protected function dropColumn(string $table, string $column): Command
    {
        // SQL Server requires even an automatically named default constraint to be removed first.
        $target = $this->tableName($table);
        $tableLiteral = $this->literal($target);
        $columnLiteral = $this->literal($column);
        $alter = $this->literal("ALTER TABLE {$target} DROP CONSTRAINT ");
        return $this->command("DECLARE @ddl nvarchar(max);
            SELECT @ddl = {$alter} + QUOTENAME(d.name) FROM sys.default_constraints d
            JOIN sys.columns c ON c.object_id = d.parent_object_id AND c.column_id = d.parent_column_id
            WHERE d.parent_object_id = OBJECT_ID({$tableLiteral}, 'U') AND c.name = {$columnLiteral};
            IF @ddl IS NOT NULL EXEC sys.sp_executesql @ddl;
            ALTER TABLE {$target} DROP COLUMN " . $this->name($column));
    }

    protected function name(string $name): string
    {
        return SqlServerIdentifiers::quote($name);
    }

    protected function autoIncrement(): string
    {
        return "IDENTITY(1,1)";
    }

    protected function stringType(int $length): string
    {
        return $length > 4000 ? "NVARCHAR(MAX)" : "NVARCHAR({$length})";
    }

    protected function textType(): string
    {
        return "NVARCHAR(MAX)";
    }

    protected function integerType(): string
    {
        return "INTEGER";
    }

    protected function bigIntegerType(): string
    {
        return "BIGINT";
    }

    protected function floatType(): string
    {
        return "FLOAT(53)";
    }

    protected function decimalType(int $precision, int $scale): string
    {
        return "DECIMAL({$precision}, {$scale})";
    }

    protected function booleanType(): string
    {
        return "BIT";
    }

    protected function dateType(): string
    {
        return "DATE";
    }

    protected function dateTimeType(): string
    {
        return "DATETIME2";
    }

    protected function timestampType(): string
    {
        return "DATETIME2";
    }

    protected function jsonType(): string
    {
        return "NVARCHAR(MAX)";
    }

    protected function binaryType(): string
    {
        return "VARBINARY(MAX)";
    }

    protected function uuidType(): string
    {
        return "UNIQUEIDENTIFIER";
    }
}
