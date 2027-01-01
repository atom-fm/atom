<?php

declare(strict_types=1);

namespace Atom\Tests;

use Atom\Application;
use Atom\ApplicationState;
use Atom\Di\Disposable;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\RequestScope;
use Atom\Router\Route;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ServiceDisposalTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app?->shutdown();
    }

    public function testNestedRequestsDisposeOnlyTheirOwnServices(): void
    {
        $app = new DisposalApplication();
        $app->initialize();
        $injector = $app->getInjector();
        Route::get("/inner", function (DisposalResource $resource) use ($injector): string {
            self::assertSame($resource, $injector->get(DisposalResource::class));
            $injector->get("temporary");
            return "inner";
        });
        Route::get("/outer", function (RequestScope $scope, DisposalResource $resource) use ($app, $injector): string {
            $scope->get("singleton");
            $scope->defer(fn() => $app->events[] = "deferred");
            self::assertSame("inner", $app->handle(new Request("GET", "/inner"))->getContent());
            self::assertSame(["temporary", "/inner"], $app->events);
            self::assertSame($resource, $injector->get(DisposalResource::class));
            $injector->get("temporary");
            $injector->get("external");
            return "outer";
        });
        self::assertSame("outer", $app->handle(new Request("GET", "/outer"))->getContent());
        self::assertSame(["temporary", "/inner", "deferred", "temporary", "/outer"], $app->events);
        self::assertSame(200, $app->handle(new Request("GET", "/inner"))->getStatus());
        $app->shutdown();
        $app->shutdown();
        self::assertSame([
            "temporary", "/inner", "deferred", "temporary", "/outer",
            "temporary", "/inner", "singleton", "temporary",
        ], $app->events);
        $this->expectException(LogicException::class);
        $injector->get("singleton");
    }

    public function testFailedRequestAndThrowingCleanupStillDisposeServices(): void
    {
        $app = new DisposalApplication();
        Route::get("/error", function (RequestScope $scope, DisposalResource $resource): never {
            $scope->defer(static fn() => throw new RuntimeException("deferred failure"));
            throw new RuntimeException("dispatch failure");
        });
        Route::get("/ok", static fn(DisposalResource $resource): string => "ok");
        try {
            $app->handle(new Request("GET", "/error"));
            self::fail("Missing cleanup failure");
        } catch (RuntimeException $error) {
            self::assertSame("deferred failure", $error->getMessage());
        }
        self::assertSame("ok", $app->handle(new Request("GET", "/ok"))->getContent());
        self::assertSame(["/error", "/ok"], $app->events);
    }

    public function testFailedBootstrapDisposesBeforeRetryAndShutdownDisposesTheReplacement(): void
    {
        $app = new DisposalApplication();
        $attempts = 0;
        $app->getLifecycle()->onBoot(static function (Application $app) use (&$attempts): void {
            $app->getInjector()->get("singleton");
            if (++$attempts === 1) {
                throw new RuntimeException("boot failure");
            }
        });
        try {
            $app->initialize();
            self::fail("Missing startup failure");
        } catch (RuntimeException $error) {
            self::assertSame("boot failure", $error->getMessage());
        }
        self::assertSame(["singleton", "temporary"], $app->events);
        $app->initialize();
        $app->shutdown();
        self::assertSame(["singleton", "temporary", "singleton", "temporary"], $app->events);
    }

    public function testSingletonFailureDoesNotPreventTerminationOrEarlierDisposals(): void
    {
        $app = new DisposalApplication();
        $app->initialize();
        $app->getInjector()->get("singleton");
        $app->getInjector()->get("throwing");
        try {
            $app->shutdown();
            self::fail("Missing disposal failure");
        } catch (RuntimeException $error) {
            self::assertSame("disposal failed", $error->getMessage());
        }
        self::assertSame(["throwing", "singleton", "temporary"], $app->events);
        self::assertSame(ApplicationState::Terminated, $app->getState());
        self::assertNull(Application::$app);
    }
}

final class DisposalApplication extends Application
{
    public array $events = [];

    protected function bootstrap(Injector $injector): void
    {
        $bindings = $this->getBindings();
        $bindings->factory(DisposalResource::class,
            fn() => new DisposalResource($this, $this->getRequest()->getPath())
        )->scoped();
        $bindings->factory("temporary", fn() => new DisposalResource($this, "temporary"))->transient();
        $bindings->factory("singleton", function (Injector $injector): DisposalResource {
            $injector->get("temporary");
            return new DisposalResource($this, "singleton");
        })->singleton();
        $bindings->factory("throwing", fn() => new DisposalResource($this, "throwing"))->singleton();
        $bindings->value("external", new DisposalResource($this, "external"));
    }
}

final readonly class DisposalResource implements Disposable
{
    public function __construct(private DisposalApplication $app, private string $name)
    {
    }

    public function dispose(): void
    {
        $this->app->events[] = $this->name;
        if ($this->name === "throwing") {
            throw new RuntimeException("disposal failed");
        }
    }
}
