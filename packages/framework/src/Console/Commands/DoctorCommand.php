<?php

declare(strict_types=1);

namespace Atom\Console\Commands;

use Atom\Application;
use Atom\Config\Env;
use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;
use Atom\Database\Connection;
use Atom\Database\Driver\AbstractPdoDriver;
use Atom\Database\Driver\SqliteDriver;
use Atom\Router\RouteConflictChecker;
use Atom\Sql\Query;
use PDO;
use Throwable;

final readonly class DoctorCommand
{
    public function __construct(private Application $application, private ConsoleOutput $output)
    {
    }

    #[ConsoleCommand("atom:doctor", "Check the runtime, storage, routes and database connectivity")]
    public function doctor(bool $offline = false): int
    {
        $paths = $this->application->getPaths();
        $root = $paths->resolve("@root");
        $conflicts = RouteConflictChecker::check($this->application->getRouter());
        $rows = [
            ["PHP", "INFO", PHP_VERSION . " (" . PHP_SAPI . ")"],
            ["PHP config", "INFO", php_ini_loaded_file() ?: "No php.ini loaded"],
            ["Environment", "INFO", Env::string("APP_ENV", "APP_ENV not set")],
            ["Application root", is_dir($root) && is_readable($root) ? "OK" : "FAIL", $root],
            $this->storage($paths->resolve("@root/storage")),
            $conflicts === []
                ? ["Routes", "OK", "No conflicts"]
                : ["Routes", "FAIL", "Conflicts found. Run php atom routes:check"],
            $this->database($offline),
        ];

        $this->output->table(["CHECK", "STATUS", "DETAILS"], $rows);
        return in_array("FAIL", array_column($rows, 1), true) ? 1 : 0;
    }

    /** @return array{string, string, string} */
    private function storage(string $path): array
    {
        if (!file_exists($path) && !is_link($path)) {
            return ["Storage", "SKIP", "No storage directory at @root/storage"];
        }
        if (!is_dir($path) || !is_writable($path)) {
            return ["Storage", "FAIL", "@root/storage must be a writable directory"];
        }

        return ["Storage", "OK", "@root/storage is writable"];
    }

    /** @return array{string, string, string} */
    private function database(bool $offline): array
    {
        if (!$this->application->getBindings()->has(Connection::class)) {
            return ["Database", "SKIP", "No connection registered"];
        }
        if ($offline) {
            return ["Database", "SKIP", "Offline mode"];
        }
        if (!extension_loaded("pdo")) {
            return ["Database", "FAIL", "Enable the PDO extension"];
        }

        try {
            $connection = $this->application->getInjector()->get(Connection::class);
            $driver = $connection->driver();
            if ($driver instanceof AbstractPdoDriver) {
                [$name, $database] = explode(":", $driver->dsn(), 2);
                if (!in_array($name, PDO::getAvailableDrivers(), true)) {
                    return ["Database", "FAIL", "Enable the pdo_{$name} extension"];
                }
                // Opening a missing SQLite file would create an empty database.
                if ($driver instanceof SqliteDriver && $database !== ":memory:" && $database !== "" && !is_file($database)) {
                    return ["Database", "FAIL", "Configured SQLite file does not exist"];
                }
            }

            if ((string) $connection->scalar(Query::select()->scalarColumn("1")) !== "1") {
                return ["Database", "FAIL", "Unexpected result from SELECT 1"];
            }
            $name = $connection->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME);
            return ["Database", "OK", "Connected via PDO ({$name})"];
        } catch (Throwable) {
            return ["Database", "FAIL", "Connection check failed. Check the PDO driver and database settings"];
        }
    }
}
