<?php

declare(strict_types=1);

namespace Atom\Database\Migration\Driver;

final readonly class PostgresMigrationDriver extends AbstractMigrationDriver
{
    protected const string APPLIED_AT_TYPE = "TIMESTAMP";

    public function tableExistsSql(): string
    {
        return "SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema = current_schema() AND table_name = :table";
    }
}
