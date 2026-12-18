<?php

declare(strict_types=1);

namespace Atom\Tests\Console;

use Atom\Application;
use Atom\Console\BufferedConsoleOutput;
use Atom\Database\Connection;
use Atom\Router\Route;
use Atom\Router\RouteEntry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DoctorCommandTest extends TestCase
{
    private Application $app;
    private string $root;

    protected function setUp(): void
    {
        $this->app = new Application();
        $this->app->initialize();
        $this->root = sys_get_temp_dir() . "/atom-doctor-" . bin2hex(random_bytes(8));
        mkdir($this->root);
        $this->app->getPaths()->alias("root", $this->root);
    }

    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
        foreach (["storage", "missing.sqlite"] as $name) {
            $path = $this->root . "/" . $name;
            if (is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                rmdir($path);
            }
        }
        rmdir($this->root);
    }

    public function testMinimalApplicationNeedsNoStorageOrDatabase(): void
    {
        $report = $this->report(0);
        self::assertStringContainsString("PHP INFO " . PHP_VERSION, $report);
        self::assertStringContainsString("Storage SKIP", $report);
        self::assertStringContainsString("Database SKIP No connection registered", $report);
        self::assertDirectoryDoesNotExist($this->root . "/storage");
    }

    public function testChecksWritableStorageAndLiveDatabase(): void
    {
        mkdir($this->root . "/storage");
        $this->app->getBindings()->value(Connection::class, Connection::sqlite(":memory:"));
        $report = $this->report(0);
        self::assertStringContainsString("Storage OK", $report);
        self::assertStringContainsString("Database OK Connected via PDO (sqlite)", $report);
    }

    public function testReportsAllFailuresWithoutCreatingSqliteDatabase(): void
    {
        touch($this->root . "/storage");
        $file = $this->root . "/missing.sqlite";
        $this->app->getBindings()->value(Connection::class, Connection::sqlite($file));
        $router = $this->app->getRouter();
        $router->add(RouteEntry::get("/items/{id}", self::class));
        $router->add(RouteEntry::get("/items/new", self::class));

        $report = $this->report(1);
        self::assertStringContainsString("Storage FAIL", $report);
        self::assertStringContainsString("Routes FAIL Conflicts found. Run php atom routes:check", $report);
        self::assertStringContainsString("Database FAIL Configured SQLite file does not exist", $report);
        self::assertFileDoesNotExist($file);
    }

    public function testOfflineSkipsResolutionAndFailuresDoNotExposeCredentials(): void
    {
        $calls = 0;
        $this->app->getBindings()->factory(Connection::class, static function () use (&$calls): never {
            ++$calls;
            throw new RuntimeException("password=secret");
        });

        self::assertStringContainsString("Database SKIP Offline mode", $this->report(0, "--offline"));
        self::assertSame(0, $calls);
        $report = $this->report(1);
        self::assertSame(1, $calls);
        self::assertStringContainsString("Database FAIL", $report);
        self::assertStringNotContainsString("secret", $report);
    }

    private function report(int $expected, string ...$options): string
    {
        $output = new BufferedConsoleOutput();
        $code = $this->app->getConsole()->run(["atom", "atom:doctor", ...$options], $output);
        self::assertSame("", $output->errors());
        self::assertSame($expected, $code, $output->output());
        return preg_replace('/ +/', ' ', $output->output());
    }
}
