<?php

declare(strict_types=1);

namespace Atom\Tests\Di;

use Atom\Di\Bindings;
use Atom\Di\Disposable;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\Provider;
use Atom\Di\TypeFactory;
use Atom\Di\TypeInfo;
use LogicException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DisposalTest extends TestCase
{
    public function testOwnershipAcrossScopesAliasesAndExternalValues(): void
    {
        $log = new DisposalLog();
        $external = new TrackedService($log, "external");
        $di = new Injector([
            Provider::value(DisposalLog::class, $log),
            Provider::value("value", $external),
            Provider::factory("unused", static fn() => throw new RuntimeException("not lazy")),
            Provider::factory("shared", fn() => new TrackedService($log, "singleton"))->singleton(),
            Provider::factory("forward", fn(Injector $i) => $i->get("shared")),
            Provider::factory("request", fn() => new TrackedService($log, "scoped"))->scoped(),
            Provider::existing("alias", "request"),
            Provider::type(TrackedService::class),
        ]);
        foreach ([1, 2] as $round) {
            $ctx = new InjectionContext();
            $ctx->set("supplied", $external);
            self::assertSame($external, $di->get("supplied", $ctx));
            self::assertSame($external, $di->get("value", $ctx));
            self::assertSame($di->get("shared", $ctx), $di->get("forward", $ctx));
            self::assertSame($di->get("request", $ctx), $di->get("alias", $ctx));
            self::assertNotSame($di->get(TrackedService::class, $ctx), $di->get(TrackedService::class, $ctx));
            $ctx->dispose();
            $ctx->dispose();
            self::assertCount($round * 3, $log->events);
        }
        $di->dispose();
        $di->dispose();
        self::assertSame(["transient", "transient", "scoped", "transient", "transient", "scoped", "singleton"], $log->events);
    }

    public function testTransientDependenciesFollowTheirSingletonEvenThroughAChild(): void
    {
        $log = new DisposalLog();
        $di = new Injector([
            Provider::value(DisposalLog::class, $log),
            Provider::type(TrackedConsumer::class)->singleton(),
        ]);
        $child = $di->createChild([
            Provider::factory("child", function (Injector $injector) use ($log) {
                $injector->get(TrackedService::class);
                return new TrackedService($log, "child");
            })->singleton(),
        ]);
        $ctx = new InjectionContext();
        $child->get(TrackedConsumer::class, $ctx);
        $child->get("child", $ctx);
        $ctx->dispose();
        self::assertSame([], $log->events);
        $child->dispose();
        self::assertSame(["child", "transient"], $log->events);
        $di->dispose();
        self::assertSame(["child", "transient", "consumer", "transient"], $log->events);
    }

    public function testUnscopedLookupsTypeFactoriesAndRebindingsAreReleased(): void
    {
        $log = new DisposalLog();
        $bindings = new Bindings();
        $bindings->value(DisposalLog::class, $log);
        $bindings->factory("service", fn() => new TrackedService($log, "old"))->singleton();
        $di = new Injector($bindings);
        $di->get("service");
        $bindings->factory("service", fn() => new TrackedService($log, "new"))->singleton();
        $di->get("service");
        $di->instantiate(TrackedService::class, ["name" => "explicit"]);
        $di->addTypeFactory(TypeFactory::match(
            fn(TypeInfo $type) => $type->name === TrackedService::class,
            fn() => new TrackedService($log, "factory")
        ));
        $di->getIfProvided(TrackedService::class);
        $di->dispose();
        self::assertSame(["factory", "explicit", "new", "old"], $log->events);
    }

    public function testSameInstanceIsOnlyDisposedOnceAndRemainingDisposalsRunAfterFailure(): void
    {
        $log = new DisposalLog();
        $one = new TrackedService($log, "one");
        $di = new Injector([
            Provider::factory("one", fn() => $one),
            Provider::factory("two", fn() => new TrackedService($log, "two", true)),
            Provider::factory("three", fn() => new TrackedService($log, "three", true)),
        ]);
        $ctx = new InjectionContext();
        foreach (["one", "two", "one", "three"] as $token) {
            $di->get($token, $ctx);
        }
        try {
            $ctx->dispose();
            self::fail("Missing disposal failure");
        } catch (RuntimeException $error) {
            self::assertSame("three", $error->getMessage());
        }
        $ctx->dispose();
        $di->dispose();
        self::assertSame(["three", "two", "one"], $log->events);
    }

    public function testDecoratingResolvedSingletonDisposesWrapperBeforeWrappedInstance(): void
    {
        $bindings = new Bindings();
        $log = new DisposalLog();
        $bindings->factory("wrapped", fn() => new TrackedService($log, "inner"))->singleton();
        $di = new Injector($bindings);
        $di->get("wrapped");
        $bindings->setProvider($di->decoratedProvider("wrapped", fn() => new TrackedService($log, "outer")));
        $di->get("wrapped");
        $di->dispose();
        self::assertSame(["outer", "inner"], $log->events);
    }

    public function testConcurrentFibersKeepTheirOwnImplicitScope(): void
    {
        $log = new DisposalLog();
        $di = new Injector([
            Provider::factory("service", static fn() => new TrackedService($log, "scoped"))->scoped(),
        ]);
        $run = static fn(InjectionContext $context) => $di->withContext($context, static function () use ($di) {
            $service = $di->get("service");
            \Fiber::suspend($service);
            return $di->get("service");
        });
        $first = new \Fiber($run);
        $second = new \Fiber($run);
        $a = $first->start($one = new InjectionContext());
        $b = $second->start($two = new InjectionContext());
        self::assertNotSame($a, $b);
        $first->resume();
        self::assertSame($a, $first->getReturn());
        $one->dispose();
        self::assertSame(["scoped"], $log->events);
        $second->resume();
        self::assertSame($b, $second->getReturn());
        $two->dispose();
        self::assertSame(["scoped", "scoped"], $log->events);
    }

    public function testClosedScopesRejectCachedAndNewResolutions(): void
    {
        $di = new Injector([Provider::value("cached", 1)]);
        $ctx = new InjectionContext();
        $di->get("cached", $ctx);
        $ctx->dispose();
        foreach ([
            fn() => $di->get("cached", $ctx),
            fn() => $di->instantiate(DisposalLog::class, context: $ctx),
            fn() => $di->invoke(static fn() => null, context: $ctx),
            fn() => $ctx->set("another", 2),
        ] as $operation) {
            try {
                $operation();
                self::fail("Accepted a closed context");
            } catch (LogicException $error) {
                self::assertStringContainsString("disposed", $error->getMessage());
            }
        }
        self::assertSame(1, $di->get("cached"));
        $di->dispose();
        $this->expectException(LogicException::class);
        $di->get("cached");
    }
}

final class DisposalLog
{
    public array $events = [];
}

final readonly class TrackedService implements Disposable
{
    public function __construct(public DisposalLog $log, private string $name = "transient", private bool $fail = false)
    {
    }

    public function dispose(): void
    {
        $this->log->events[] = $this->name;
        if ($this->fail) {
            throw new RuntimeException($this->name);
        }
    }
}

final readonly class TrackedConsumer implements Disposable
{
    public function __construct(private TrackedService $service)
    {
    }

    public function dispose(): void
    {
        $this->service->log->events[] = "consumer";
    }
}
