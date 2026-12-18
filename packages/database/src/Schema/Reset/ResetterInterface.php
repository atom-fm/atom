<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Reset;

use Atom\Database\Connection;

interface ResetterInterface
{
    public function reset(Connection $connection): void;
}
