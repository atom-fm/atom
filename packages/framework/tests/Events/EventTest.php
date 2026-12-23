<?php

declare(strict_types=1);

namespace Atom\Tests\Events;

use Atom\Application;
use Atom\Console\BufferedConsoleOutput;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\ServiceProviderRegistry;
use Atom\Events\Attributes\Listen;
use Atom\Events\Event;
use Atom\Events\EventDispatcher;
use Atom\Events\EventRegistry;
use Atom\Events\EventServices;
use Atom\Http\Request;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Router\Route;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class EventTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
    }

    public function testEventsAreOptIn(): void
    {
        $app = new class extends Application {
            protected function events(EventRegistry $events): void
            {
                throw new RuntimeException("Unexpected registration");
            }
        };
        $app->initialize();
        self::assertFalse($app->getBindings()->has(EventRegistry::class));
        self::assertFalse($app->getConsole()->commands()->has("events:list"));
        $this->expectException(DependencyResolutionException::class);
        $this->expectExceptionMessage("Register EventServices");
        Event::dispatch(new Published());
    }

    public function testMethodsUnionsInvokablesAndClosuresRunInRegistrationOrder(): void
    {
        $app = new EventApplication();
        $app->initialize();
        $app->initialize();
        $app->registerModule(new class implements ModuleInterface {
            public function register(ModuleContext $context): void
            {
                $context->events()->listen(Published::class, static function (Published $event): void {
                    $event->calls[] = "module";
                });
            }
        });
        $published = new Published();
        Event::dispatch($published);
        self::assertSame(["published", "both", "invoke", "closure", "module"], $published->calls);

        $deleted = new Deleted();
        $app->getEventDispatcher()->dispatch($deleted);
        self::assertSame(["both"], $deleted->calls);

        $other = new class extends Published {};
        Event::dispatch($other);
        self::assertSame([], $other->calls);
    }

    #[TestWith(["method"])]
    #[TestWith(["invokable"])]
    #[TestWith(["closure"])]
    public function testReferenceListenerCannotReplaceTheEventForLaterListeners(string $kind): void
    {
        $injector = ServiceProviderRegistry::create()->add(EventServices::class)->injector();
        $registry = $injector->get(EventRegistry::class);
        match ($kind) {
            "method" => $registry->register(ReferenceListener::class),
            "invokable" => $registry->listen(Published::class, ReferenceListener::class),
            "closure" => $registry->listen(Published::class, static function (Published &$event): void {
                $event->calls[] = "closure";
                $event = new Published();
            }),
        };
        $original = new Published();
        $registry->listen(Published::class, static function (Published $event) use ($original): void {
            self::assertSame($original, $event);
            $event->calls[] = "next";
        });

        $injector->get(EventDispatcher::class)->dispatch($original);
        self::assertSame([$kind, "next"], $original->calls);
    }

    public function testInjectingDispatcherWithoutProviderExplainsHowToEnableEvents(): void
    {
        $app = new Application();
        $app->initialize();
        $this->expectException(DependencyResolutionException::class);
        $this->expectExceptionMessage("Register EventServices in Application::services()");
        $app->getInjector()->invoke(static fn(EventDispatcher $events) => $events);
    }

    public function testInjectedDispatcherAndFacadeUseTheSameRequestScope(): void
    {
        $app = new EventApplication();
        $app->initialize();
        $app->getBindings()->bind(RequestListener::class)->toSelf()->scoped();
        $app->getInjector()->get(EventRegistry::class)->listen(RequestEvent::class, RequestListener::class);
        $seen = [];
        Route::get("/", static function (EventDispatcher $dispatcher) use (&$seen): string {
            $event = new RequestEvent();
            $dispatcher->dispatch($event);
            Event::dispatch($event);
            $seen[] = $event->listeners;
            return "ok";
        });
        foreach ([0, 1] as $index) {
            $request = new Request("GET", "/");
            self::assertSame("ok", $app->handle($request)->getContent());
            self::assertCount(2, $seen[$index]);
            self::assertSame($seen[$index][0], $seen[$index][1]);
            self::assertSame($request, $seen[$index][0]->request);
        }
        self::assertNotSame($seen[0][0], $seen[1][0]);
    }

    public function testListingAndUnrelatedDispatchDoNotResolveListeners(): void
    {
        $app = new EventApplication();
        $app->initialize();
        $created = 0;
        $app->getBindings()->bind(ArticleListener::class)->toFactory(static function () use (&$created): ArticleListener {
            ++$created;
            return new ArticleListener();
        });
        $output = new BufferedConsoleOutput();
        self::assertSame(0, $app->getConsole()->run(["atom", "events:list"], $output));
        foreach ([Published::class, Deleted::class, "ArticleListener::published", "Notify::__invoke", "Closure"] as $label) {
            self::assertStringContainsString($label, $output->output());
        }
        self::assertSame(2, substr_count($output->output(), "ArticleListener::both"));
        Event::dispatch(new RequestEvent());
        self::assertSame(0, $created);
        Event::dispatch(new Deleted());
        self::assertSame(1, $created);
    }

    public function testListenerExceptionsStopDispatchAndPropagateUnchanged(): void
    {
        $injector = ServiceProviderRegistry::create()->add(EventServices::class)->injector();
        $failure = new RuntimeException("Stop");
        $injector->get(EventRegistry::class)->listen(Published::class, [
            static fn(Published $event) => throw $failure,
            static fn(Published $event) => self::fail("Should not run"),
        ]);
        try {
            $injector->get(EventDispatcher::class)->dispatch(new Published());
            self::fail("Expected listener failure");
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
    }

    public function testAnInvokableClassIsCheckedOnlyWhenItsEventIsDispatched(): void
    {
        $injector = ServiceProviderRegistry::create()->add(EventServices::class)->injector();
        $injector->get(EventRegistry::class)->listen(Published::class, ArticleListener::class);
        $dispatcher = $injector->get(EventDispatcher::class);
        $dispatcher->dispatch(new Deleted());
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("ArticleListener::__invoke");
        $dispatcher->dispatch(new Published());
    }

    public function testPrivateListenersFailDuringRegistration(): void
    {
        $listener = new class {
            #[Listen]
            private function invalid(Published $event): void {}
        };
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("public instance method");
        (new EventRegistry())->register($listener::class);
    }

    public function testInvalidAttributeDoesNotLeavePartialRegistrations(): void
    {
        $registry = new EventRegistry();
        $listener = new class {
            #[Listen]
            public function invalid(Published|string $event): void {}
        };
        try {
            $registry->register($listener::class);
            self::fail("Expected invalid listener");
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString("::invalid", $error->getMessage());
            self::assertSame([], $registry->all());
        }
    }
}

final class EventApplication extends Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(EventServices::class);
    }

    protected function events(EventRegistry $events): void
    {
        $events->register(ArticleListener::class);
        $events->listen(Published::class, [
            Notify::class,
            static function (Published $event): void {
                $event->calls[] = "closure";
            },
        ]);
    }
}

class Published
{
    public array $calls = [];
}

final class Deleted
{
    public array $calls = [];
}

final class ArticleListener
{
    #[Listen]
    public function published(Published $event): void
    {
        $event->calls[] = "published";
    }

    #[Listen]
    public function both(Published|Deleted $event): void
    {
        $event->calls[] = "both";
    }

    public function helper(Published $event): void
    {
        $event->calls[] = "unexpected";
    }
}

final class ReferenceListener
{
    #[Listen]
    public function published(Published &$event): void
    {
        $event->calls[] = "method";
        $event = new Published();
    }

    public function __invoke(Published &$event): void
    {
        $event->calls[] = "invokable";
        $event = new Published();
    }
}

final class Notify
{
    public function __invoke(Published $event): void
    {
        $event->calls[] = "invoke";
    }
}

final class RequestEvent
{
    public array $listeners = [];
}

final readonly class RequestListener
{
    public function __construct(public Request $request) {}

    public function __invoke(RequestEvent $event): void
    {
        $event->listeners[] = $this;
    }
}
