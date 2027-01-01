<?php

declare(strict_types=1);

namespace Atom\Tests;

use Atom\Application;
use Atom\Database\Connection;
use Atom\Database\DatabaseServices;
use Atom\Database\Driver\SqliteDriver;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\RequestCleanup;
use Atom\Router\Route;
use Atom\Session\SessionServices;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RequestCleanupTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app?->shutdown();
    }

    public function testCleanupRunsOnceInReverseOrderAndContinuesAfterFailure(): void
    {
        $app = new CleanupApplication();
        try {
            $app->handle(new Request("GET", "/defer"));
            self::fail("Expected cleanup failure");
        } catch (RuntimeException $error) {
            self::assertSame("cleanup failed", $error->getMessage());
        }
        self::assertSame(["last", "first", "bootstrap"], $app->events);
        self::assertSame(200, $app->handle(new Request("GET", "/check"))->getStatus());
        self::assertSame(["last", "first", "bootstrap", "bootstrap"], $app->events);
    }

    #[TestWith(["fail", 500])]
    #[TestWith(["return", 200])]
    public function testUnfinishedTransactionsAreRolledBackAfterOuterRequest(string $mode, int $status): void
    {
        $app = new CleanupApplication();
        $result = $app->handle(new Request("GET", "/transaction/$mode"));
        self::assertSame($status, $result->getStatus());
        self::assertSame("open", $app->nested);
        self::assertSame("closed", $app->handle(new Request("GET", "/check"))->getContent());
        self::assertSame(["bootstrap", "bootstrap"], $app->events);
        $pdo = $app->getInjector()->get(Connection::class)->pdo();
        self::assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM records")->fetchColumn());
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(["return"])]
    #[TestWith(["throw"])]
    public function testSessionReopenedDuringEmissionIsClosedEvenWhenStreamingFails(string $mode): void
    {
        $directory = sys_get_temp_dir() . "/atom-cleanup-" . bin2hex(random_bytes(8));
        mkdir($directory);
        ini_set("session.save_path", $directory);
        try {
            $app = new CleanupApplication();
            try {
                $result = $app->run(new Request("GET", "/stream/$mode"));
                self::assertSame("return", $mode);
                self::assertSame(200, $result->getStatus());
            } catch (RuntimeException $error) {
                self::assertSame("throw", $mode);
                self::assertSame("stream failed", $error->getMessage());
            }
            self::assertSame(PHP_SESSION_NONE, session_status());
            self::assertEmpty($_SESSION);
            self::assertSame("guest", $app->handle(new Request("GET", "/session"))->getContent());
            self::assertSame("closed", $app->handle(new Request("GET", "/check"))->getContent());
        } finally {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_abort();
            }
            foreach (glob($directory . "/*") ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}

final class CleanupApplication extends Application
{
    /** @var list<string> */
    public array $events = [];
    public string $nested = "";

    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(new DatabaseServices(SqliteDriver::memory()))->add(SessionServices::class);
    }

    protected function bootstrap(Injector $injector): void
    {
        $this->getLifecycle()->onRequestEnd(function (): void {
            $this->events[] = "bootstrap";
        });
        Route::get("/defer", function (RequestCleanup $cleanup): string {
            $cleanup->defer(function (): void {
                $this->events[] = "first";
            });
            $cleanup->defer(function (): never {
                $this->events[] = "last";
                throw new RuntimeException("cleanup failed");
            });
            return "ok";
        });
        Route::get("/transaction/{mode}", function (Connection $db, string $mode): string {
            $pdo = $db->pdo();
            $pdo->exec("CREATE TABLE records (id INTEGER)");
            $pdo->exec("INSERT INTO records VALUES (1)");
            $pdo->beginTransaction();
            $pdo->exec("INSERT INTO records VALUES (2)");
            $this->nested = $this->handle(new Request("GET", "/check"))->getContent();
            if ($mode === "fail") {
                throw new RuntimeException("dispatch failed");
            }
            return "ok";
        });
        Route::get("/check", static fn(Connection $db): string => $db->pdo()->inTransaction() ? "open" : "closed");
        Route::get("/session", fn(): string => $this->getSession()->get("user", "guest"));
        Route::get("/stream/{mode}", function (Response $response, Connection $db, string $mode): Response {
            $this->getSession()->put("user", "first");
            return $response->stream(function () use ($db, $mode): void {
                $db->pdo()->beginTransaction();
                $this->getSession()->put("user", "late");
                if ($mode === "throw") {
                    throw new RuntimeException("stream failed");
                }
            });
        });
    }
}
