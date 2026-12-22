<?php

declare(strict_types=1);

namespace Atom\Database\Schema\Reset;

use Atom\Database\Connection;
use Atom\Database\Lock\FirebirdLockManager;

final readonly class FirebirdResetter implements ResetterInterface
{
    public function reset(Connection $connection): void
    {
        $quote = $connection->quoteIdentifier(...);
        $reset = static function () use ($connection, $quote): void {
            $keys = $connection->all(
                'SELECT TRIM(TRAILING FROM RDB$RELATION_NAME) AS "tbl",
                        TRIM(TRAILING FROM RDB$CONSTRAINT_NAME) AS "key_name"
                 FROM RDB$RELATION_CONSTRAINTS WHERE RDB$CONSTRAINT_TYPE = \'FOREIGN KEY\''
            );
            foreach ($keys as $key) {
                $connection->execute("ALTER TABLE " . $quote($key["tbl"]) . " DROP CONSTRAINT " . $quote($key["key_name"]));
            }
            $tables = $connection->all(
                'SELECT TRIM(TRAILING FROM RDB$RELATION_NAME) AS "name" FROM RDB$RELATIONS
                 WHERE RDB$SYSTEM_FLAG = 0 AND RDB$VIEW_BLR IS NULL AND RDB$RELATION_NAME <> :locks',
                ["locks" => FirebirdLockManager::TABLE]
            );
            foreach ($tables as $table) {
                $connection->execute("DROP TABLE " . $quote($table["name"]));
            }
        };
        if ($connection->pdo()->inTransaction()) {
            $reset();
        } else {
            $connection->transaction($reset);
        }
    }
}
