<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Reset;

use Atom\Database\Connection;

final readonly class SqliteResetter implements ResetterInterface
{
    public function reset(Connection $connection): void
    {
        $connection->execute("PRAGMA foreign_keys = OFF");

        try {
            $tables = $connection->all(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
            );

            foreach ($tables as $table) {
                $connection->execute("DROP TABLE " . $this->name((string) $table["name"]));
            }
        } finally {
            $connection->execute("PRAGMA foreign_keys = ON");
        }
    }

    private function name(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }
}
