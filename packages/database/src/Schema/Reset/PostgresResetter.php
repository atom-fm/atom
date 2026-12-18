<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Reset;

use Atom\Database\Connection;

final readonly class PostgresResetter implements ResetterInterface
{
    public function reset(Connection $connection): void
    {
        $tables = $connection->all(
            "SELECT tablename FROM pg_tables WHERE schemaname = current_schema()"
        );

        foreach ($tables as $table) {
            $connection->execute("DROP TABLE " . $this->name((string) $table["tablename"]) . " CASCADE");
        }
    }

    private function name(string $name): string
    {
        return '"' . str_replace('"', '""', $name) . '"';
    }
}
