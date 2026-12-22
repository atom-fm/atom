<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

use Atom\Database\Connection;
use RuntimeException;

final readonly class SqlServerLockManager implements LockManagerInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function acquire(string $name): ?Lock
    {
        $key = ["name" => "atom:" . hash("sha256", $name)];
        $result = $this->connection->scalar(
            "DECLARE @rc int; EXEC @rc = sys.sp_getapplock @Resource = :name, @LockMode = 'Exclusive',
             @LockOwner = 'Session', @LockTimeout = 0; SELECT @rc",
            $key
        );
        if ((int) $result === -1) {
            return null;
        }
        if ($result === false || (int) $result < 0) {
            throw new RuntimeException("SQL Server application lock failed (return code {$result}).");
        }
        return new Lock(fn() => $this->connection->execute(
            "EXEC sys.sp_releaseapplock @Resource = :name, @LockOwner = 'Session'", $key
        ));
    }
}
