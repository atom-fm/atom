<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

final class PostgresCompiler extends AbstractSqlCompiler
{
    protected const string IDENTIFIER_QUOTE = '"';
    protected const ?string DELETE_LIMIT_ERROR = "PostgreSQL does not support DELETE LIMIT.";

    protected function compileLimit(?int $limit, ?int $offset): string
    {
        return parent::compileLimit($limit, null) . ($offset === null ? "" : " OFFSET {$offset}");
    }

    protected function compileIlike(string $column, mixed $value): string
    {
        return "{$column} ILIKE {$this->bind($value)}";
    }
}
