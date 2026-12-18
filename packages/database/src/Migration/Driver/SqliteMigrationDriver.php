<?php

declare(strict_types=1);

namespace Atom\Database\Migration\Driver;

final readonly class SqliteMigrationDriver extends AbstractMigrationDriver
{
    public function tableExistsSql(): string
    {
        return "SELECT COUNT(*) FROM sqlite_master WHERE type = 'table' AND name = :table";
    }
}
