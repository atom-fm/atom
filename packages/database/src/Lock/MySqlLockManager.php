<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

use Atom\Database\Connection;

final readonly class MySqlLockManager implements LockManagerInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function acquire(string $name): ?Lock
    {
        $acquired = (int) $this->connection->scalar(
            "SELECT GET_LOCK(:name, 0)",
            [":name" => $name]
        ) === 1;

        if (!$acquired) {
            return null;
        }

        return new Lock(fn() => $this->connection->scalar(
            "SELECT RELEASE_LOCK(:name)",
            [":name" => $name]
        ));
    }
}
