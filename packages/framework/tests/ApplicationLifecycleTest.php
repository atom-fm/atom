<?php

declare(strict_types=1);

namespace Atom\Tests;

use Atom\Application;
use Atom\ApplicationLifecycle;
use Atom\ApplicationState;
use Atom\Database\DatabaseServices;
use Atom\Database\Driver\SqliteDriver;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\Request;
use Atom\Orm\Db;
use Atom\Orm\DefaultDatabase;
use Atom\RequestCleanup;
use Atom\RequestScope;
use Atom\Router\Route;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ApplicationLifecycleTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app?->shutdown();
    }

    private function rejects(callable $operation, string $message): void
    {
        try {
            $operation();
            self::fail("Expected lifecycle operation to be rejected");
        } catch (LogicException $error) {
            self::assertStringContainsString($message, $error->getMessage());
        }
    }

    public function testFailedBootUnwindsOnlyItsRegistrationsAndCanRetry(): void
    {
        $app = new class extends Application {
            public array $events = [];
            public int $attempt = 0;

            protected function bootstrap(Injector $injector): void
            {
                $attempt = ++$this->attempt;
                $hooks = $injector->get(ApplicationLifecycle::class);
                $hooks->onShutdown(fn() => $this->events[] = "stop$attempt");
                $hooks->onRequestStart(fn() => $this->events[] = "start$attempt");
                Route::get("/ok", static fn() => "ok");
                if ($attempt === 1) {
                    $this->initialize();
                }
            }
        };
        self::assertSame(ApplicationState::Created, $app->getState());
        $app->getLifecycle()->onBoot(fn() => $app->events[] = "boot");
        $app->getLifecycle()->onShutdown(fn() => $app->events[] = "last");
        $this->rejects($app->initialize(...), "Initializing");
        self::assertSame(ApplicationState::Failed, $app->getState());
        self::assertSame(["stop1"], $app->events);
        self::assertCount(0, $app->getRouter()->getAllRoutes());
        $app->initialize();
        $app->initialize();
        self::assertSame(ApplicationState::Ready, $app->getState());
        self::assertSame(2, $app->attempt);
        self::assertSame("ok", $app->handle(new Request("GET", "/ok"))->getContent());
        $app->shutdown();
        $app->shutdown();
        self::assertSame(["stop1", "boot", "start2", "stop2", "last"], $app->events);
        self::assertSame(ApplicationState::Terminated, $app->getState());
        $this->rejects($app->initialize(...), "Terminated");
        $this->rejects($app->handle(...), "Terminated");
    }

    public function testNestedScopesRestoreParentAndRawInjectorUsesTheCurrentCleanup(): void
    {
        $app = new Application();
        $events = [];
        $scopes = [];
        $hooks = $app->getLifecycle();
        $hooks->onRequestStart(function (RequestScope $scope) use (&$events, &$scopes): void {
            $scopes[] = $scope;
            $events[] = "start " . $scope->get(Request::class)->getPath();
        });
        $hooks->onRequestEnd(function (RequestScope $scope) use (&$events): void {
            $events[] = "end " . $scope->get(Request::class)->getPath();
        });
        Route::get("/inner", function (RequestScope $scope) use ($app, &$events, &$scopes): string {
            $scopes[] = $scope;
            self::assertSame($scopes[0], $scope->parent);
            self::assertTrue($scope->isNested());
            self::assertSame($scope->parent, $scope->parent->get(RequestScope::class));
            self::assertSame($scope, $app->getRequestScope());
            self::assertSame($scope->getRoute(), $app->getCurrentRoute());
            self::assertNotSame($scope->cleanup, $scope->parent->cleanup);
            $scope->defer(function () use (&$events): void { $events[] = "inner"; });
            return "inside";
        });
        Route::get("/outer", function (RequestScope $scope, RequestCleanup $cleanup) use ($app, &$events): string {
            self::assertSame($scope, $app->getInjector()->get(RequestScope::class));
            self::assertSame($scope->cleanup, $cleanup);
            self::assertFalse($scope->isNested());
            $app->getInjector()->get(RequestCleanup::class)->defer(function () use (&$events): void {
                $events[] = "outer";
            });
            $this->rejects($app->shutdown(...), "handling");
            $this->rejects(fn() => $app->getLifecycle()->onShutdown(static fn() => null), "before boot");
            self::assertSame("inside", $app->handle(new Request("GET", "/inner"))->getContent());
            self::assertSame($scope, $app->getRequestScope());
            self::assertSame("/outer", $app->getRequest()->getPath());
            return "outside";
        });
        self::assertSame("outside", $app->handle(new Request("GET", "/outer"))->getContent());
        self::assertSame(404, $app->handle(new Request("GET", "/missing"))->getStatus());
        self::assertSame(["start /outer", "inner", "outer", "end /outer", "start /missing", "end /missing"], $events);
        self::assertNotSame($scopes[0], $scopes[2]);
        foreach ($scopes as $scope) {
            self::assertTrue($scope->cleanup->isClosed());
            $this->rejects(fn() => $scope->defer(static fn() => null), "after request cleanup");
            $this->rejects(fn() => $scope->get(Request::class), "ended");
        }
        $this->rejects($app->getRequestScope(...), "No active request");
        foreach ([RequestScope::class, RequestCleanup::class] as $token) {
            try {
                $app->getInjector()->get($token);
                self::fail("Resolved $token outside a request");
            } catch (DependencyResolutionException $error) {
                self::assertInstanceOf(LogicException::class, $error->getPrevious());
                self::assertStringContainsString("No active request scope", $error->getMessage());
            }
        }
    }

    public function testStartFailureStillRunsDeferredWorkAndAllEndHooks(): void
    {
        $app = new Application();
        $events = [];
        $hooks = $app->getLifecycle();
        $hooks->onRequestStart(function (RequestScope $scope) use (&$events): void {
            $scope->defer(function () use (&$events): void { $events[] = "cleanup"; });
            throw new RuntimeException("start failed");
        });
        $hooks->onRequestEnd(function () use (&$events): void { $events[] = "end"; });
        $hooks->onRequestEnd(static fn() => throw new RuntimeException("end failed"));
        try {
            $app->handle(new Request("GET", "/"));
            self::fail("Missing hook failure");
        } catch (RuntimeException $error) {
            self::assertSame("end failed", $error->getMessage());
        }
        self::assertSame(["cleanup", "end"], $events);
        $this->rejects($app->getRequestScope(...), "No active request");
    }

    public function testShutdownPreservesAReplacementDefaultDatabase(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(new DatabaseServices(SqliteDriver::memory()));
            }
        };
        $app->initialize();
        $other = new Db(\Atom\Database\Connection::sqlite(":memory:"));
        DefaultDatabase::set($other);
        try {
            $app->shutdown();
            self::assertSame($other, DefaultDatabase::get());
        } finally {
            DefaultDatabase::clearIfCurrent($other);
        }
    }

    public function testShutdownReleasesSharedStateEvenWhenAHookFails(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(new DatabaseServices(SqliteDriver::memory()));
            }
        };
        $events = [];
        $app->getLifecycle()->onShutdown(function (Application $app) use (&$events): void {
            $events[] = $app->getState();
            $app->shutdown();
        });
        $app->getLifecycle()->onShutdown(static fn() => throw new RuntimeException("shutdown failed"));
        $app->initialize();
        self::assertSame($app->getInjector()->get(Db::class), DefaultDatabase::get());
        $connection = DefaultDatabase::get()->connection();
        $pdo = $connection->pdo();
        $pdo->beginTransaction();
        try {
            $app->shutdown();
            self::fail("Missing shutdown failure");
        } catch (RuntimeException $error) {
            self::assertSame("shutdown failed", $error->getMessage());
        }
        self::assertFalse($pdo->inTransaction());
        self::assertNotSame($pdo, $connection->pdo());
        self::assertSame([ApplicationState::Terminating], $events);
        self::assertNull(Application::$app);
        self::assertSame(ApplicationState::Terminated, $app->getState());
        foreach ([DefaultDatabase::get(...), Route::getRouter(...), $app->getInjector(...)] as $get) {
            try {
                $get();
                self::fail("Resource still available after shutdown");
            } catch (RuntimeException $error) {
                self::assertNotEmpty($error->getMessage());
            }
        }
        $next = new Application();
        $app->shutdown();
        self::assertSame($next, Application::$app);
        self::assertSame($next->getRouter(), Route::getRouter());
        $next->shutdown();
        self::assertSame(ApplicationState::Terminated, $next->getState());
    }
}
