<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

use Atom\Database\Connection;

final readonly class PostgresLockManager implements LockManagerInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function acquire(string $name): ?Lock
    {
        $key = $this->key($name);
        $acquired = (bool) $this->connection->scalar(
            "SELECT pg_try_advisory_lock(:key)",
            [":key" => $key]
        );

        if (!$acquired) {
            return null;
        }

        return new Lock(fn() => $this->connection->scalar(
            "SELECT pg_advisory_unlock(:key)",
            [":key" => $key]
        ));
    }

    private function key(string $name): int
    {
        $hex = substr(hash("sha256", $name), 0, 15);

        return (int) hexdec($hex);
    }
}
