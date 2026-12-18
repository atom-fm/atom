<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

final class SqliteCompiler extends AbstractSqlCompiler
{
    protected const string IDENTIFIER_QUOTE = '"';
    protected const ?string UNBOUNDED_LIMIT = "-1";
    protected const ?string DELETE_LIMIT_ERROR = "The SQLite compiler does not support DELETE LIMIT.";
}
