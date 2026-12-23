<?php

declare(strict_types=1);

namespace Atom\Database;

use Atom\Database\Driver\FirebirdDriver;
use Atom\Database\Driver\MySqlDriver;
use Atom\Database\Driver\PostgresDriver;
use Atom\Database\Driver\SqliteDriver;
use Atom\Database\Driver\SqlServerDriver;

final readonly class DatabaseDriverFactory
{
    public function __construct(private string $root = "")
    {
    }

    public static function fromEnv(string $root = ""): DriverInterface
    {
        return (new self($root))->create(DatabaseConfig::fromEnv());
    }

    public function create(DatabaseConfig $config): DriverInterface
    {
        $driver = strtolower($config->driver);
        if ($driver === "sqlite") {
            return new SqliteDriver($this->path($config->database), $config->options);
        }

        $settings = [
            "database" => $config->database,
            "host" => $config->host,
            "port" => $config->port,
            "username" => $config->username,
            "password" => $config->password,
            "options" => $config->options,
        ];

        return match ($driver) {
            "sqlsrv" => new SqlServerDriver(...$settings),
            "firebird" => new FirebirdDriver(...$settings, charset: strcasecmp($config->charset, "utf8mb4") === 0 ? "UTF8" : $config->charset),
            "mysql", "mariadb" => new MySqlDriver(...$settings, charset: $config->charset),
            "pgsql", "postgres", "postgresql" => new PostgresDriver(...$settings),
            default => throw new DatabaseDriverFactoryException("Unsupported database driver '{$config->driver}'."),
        };
    }

    private function path(string $path): string
    {
        if ($path === ":memory:" || $this->root === "" || preg_match('/^(?:[A-Za-z]:[\/\\\\]|[\/\\\\])/', $path) === 1) {
            return $path;
        }

        return rtrim($this->root, "/\\") . "/" . ltrim($path, "/\\");
    }
}
