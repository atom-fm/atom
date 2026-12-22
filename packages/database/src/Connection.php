<?php

declare(strict_types=1);

namespace Atom\Database;

use Atom\Database\Driver\FirebirdDriver;
use Atom\Database\Driver\MySqlDriver;
use Atom\Database\Driver\PostgresDriver;
use Atom\Database\Driver\SqliteDriver;
use Atom\Database\Driver\SqlServerDriver;
use Atom\Orm\PdoConnection;

final class Connection extends PdoConnection
{
    public function __construct(private readonly DriverInterface $driver)
    {
        parent::__construct($driver->connect(...), $driver->compiler());
    }

    /** @param array<int, mixed> $options */
    public static function sqlite(string $path, array $options = []): self
    {
        return new self(new SqliteDriver($path, $options));
    }

    /** @param array<int, mixed> $options */
    public static function mysql(
        string $database,
        string $host = "localhost",
        ?string $username = null,
        ?string $password = null,
        ?int $port = null,
        string $charset = "utf8mb4",
        array $options = []
    ): self {
        return new self(new MySqlDriver($database, $host, $username, $password, $port, $charset, $options));
    }

    /** @param array<int, mixed> $options */
    public static function postgres(
        string $database,
        string $host = "localhost",
        ?string $username = null,
        ?string $password = null,
        ?int $port = null,
        array $options = []
    ): self {
        return new self(new PostgresDriver($database, $host, $username, $password, $port, $options));
    }

    /** @param array<int, mixed> $options */
    public static function firebird(
        string $database,
        ?string $host = "localhost",
        ?string $username = null,
        ?string $password = null,
        ?int $port = null,
        string $charset = "UTF8",
        array $options = []
    ): self {
        return new self(new FirebirdDriver($database, $host, $username, $password, $port, $charset, $options));
    }

    /** @param array<int, mixed> $options */
    public static function sqlServer(
        string $database,
        string $host = "localhost",
        ?string $username = null,
        ?string $password = null,
        ?int $port = null,
        array $options = []
    ): self {
        return new self(new SqlServerDriver($database, $host, $username, $password, $port, $options));
    }

    public function driver(): DriverInterface
    {
        return $this->driver;
    }

    /** Quote one literal identifier. Quote each part of a qualified name separately. */
    public function quoteIdentifier(string $identifier): string
    {
        return $this->driver->migrationRepositoryDriver()->quoteIdentifier($identifier);
    }
}
