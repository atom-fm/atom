<?php

declare(strict_types=1);

namespace Atom\Database\Migration\Driver;

final readonly class MySqlMigrationDriver extends AbstractMigrationDriver
{
    protected const string IDENTIFIER_QUOTE = "`";

    public function tableExistsSql(): string
    {
        return "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :table";
    }
}
