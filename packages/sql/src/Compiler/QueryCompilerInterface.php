<?php

declare(strict_types=1);

namespace Atom\Sql\Compiler;

use Atom\Sql\Command;
use Atom\Sql\SqlQueryInterface;

interface QueryCompilerInterface
{
    public function compile(SqlQueryInterface $query): Command;
}
