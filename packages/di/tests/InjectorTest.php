<?php

declare(strict_types=1);

namespace Atom\Tests\Di;

use Atom\Di\Attributes\Inject;
use Atom\Di\Bindings;
use Atom\Di\Exception\CircularDependencyException;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\Exception\ScopedDependencyException;
use Atom\Di\Exception\UnrecoverableDependencyException;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\Provider;
use Atom\Di\ProviderLifetime;
use Atom\Di\TypeFactory;
use Atom\Di\TypeInfo;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class InjectorTest extends TestCase
{
    public function testProvidedLookupSkipsAutowiringButHonorsTypeFactories(): void
    {
        $injector = new Injector();
        self::assertNull($injector->getIfProvided(DiRequestState::class));
        self::assertInstanceOf(DiRequestState::class, $injector->get(DiRequestState::class));

        $state = new DiRequestState();
        $injector->addTypeFactory(TypeFactory::match(
            static fn(TypeInfo $type): bool => $type->name === DiRequestState::class,
            static fn(): DiRequestState => $state
        ));
        self::assertSame($state, $injector->getIfProvided(DiRequestState::class));
    }

    public function testConstructorPlanResolvesEachContextAndExplicitOverride(): void
    {
        $injector = new Injector();
        $override = new DiRequestState();
        foreach ([new InjectionContext(), new InjectionContext()] as $context) {
            $state = new DiRequestState();
            $context->set(DiRequestState::class, $state);
            $controller = $injector->instantiate(DiController::class, context: $context);
            self::assertSame($state, $controller->state);
            $explicit = $injector->instantiate(DiController::class, ["state" => $override], $context);
            self::assertSame($override, $explicit->state);
        }
    }

    public function testConstructorPlanReadsCurrentBindingsAndCreatesFreshDefaults(): void
    {
        $bindings = new Bindings();
        $injector = new Injector($bindings);
        foreach (["first", "second"] as $value) {
            $bindings->setProvider(Provider::value("config", [$value]));
            self::assertSame([$value], $injector->get(DiConfiguredService::class)->config);
        }

        $first = $injector->instantiate(DiDefaultObject::class);
        $second = $injector->instantiate(DiDefaultObject::class);
        self::assertNotSame($first->value, $second->value);
        self::assertNull($injector->instantiate(DiDefaultObject::class, ["value" => null])->value);
    }

    #[TestWith([ProviderLifetime::Singleton])]
    #[TestWith([ProviderLifetime::Scoped])]
    #[TestWith([ProviderLifetime::Transient])]
    public function testDecoratingAFactoryPreservesLazyResolutionAndLifetime(ProviderLifetime $lifetime): void
    {
        $bindings = new Bindings();
        $calls = 0;
        $bindings->setProvider(Provider::factory("service", static function () use (&$calls): int {
            return ++$calls;
        }, $lifetime));
        $injector = Injector::create($bindings);
        $bindings->setProvider($injector->decoratedProvider("service", static fn(int $value) => $value * 10));
        self::assertSame(0, $calls);
        $context = new InjectionContext();
        self::assertSame(10, $injector->get("service", $context));
        self::assertSame($lifetime === ProviderLifetime::Transient ? 20 : 10, $injector->get("service", $context));
        self::assertSame(match ($lifetime) {
            ProviderLifetime::Singleton => 10,
            ProviderLifetime::Scoped => 20,
            ProviderLifetime::Transient => 30,
        }, $injector->get("service", new InjectionContext()));
    }

    public function testResolvesClassProviderWithConstructorDependencies(): void
    {
        $injector = Injector::create([
            Provider::type(DiDatabaseInterface::class, DiDatabase::class),
            Provider::type(DiRepository::class),
        ]);

        $repository = $injector->get(DiRepository::class);

        $this->assertInstanceOf(DiRepository::class, $repository);
        $this->assertInstanceOf(DiDatabase::class, $repository->database);
    }

    public function testFluentBindingsResolveTypeValueFactoryAndExistingProviders(): void
    {
        $bindings = Bindings::create();
        $bindings->bind(DiDatabaseInterface::class)->to(DiDatabase::class);
        $bindings->type(DiRepository::class);
        $bindings->value("prefix", "atom");
        $bindings->factory("name", fn(Injector $injector, InjectionContext $context): string =>
            $injector->get("prefix", $context) . "-framework");
        $bindings->existing("alias", "name");

        $injector = Injector::create($bindings);

        $this->assertTrue($bindings->has(DiDatabaseInterface::class));
        $this->assertFalse($bindings->has("missing"));
        $this->assertInstanceOf(DiRepository::class, $injector->get(DiRepository::class));
        $this->assertSame("atom-framework", $injector->get("alias"));
    }

    public function testFluentBindingsConfigureLifetimes(): void
    {
        $bindings = Bindings::create();
        $bindings->bind(DiRequestState::class)->toSelf()->scoped();
        $injector = Injector::create($bindings);
        $context = new InjectionContext();

        $first = $injector->get(DiRequestState::class, $context);
        $second = $injector->get(DiRequestState::class, $context);

        $this->assertSame($first, $second);
    }

    public function testLastBindingWinsBeforeResolution(): void
    {
        $bindings = Bindings::create();
        $bindings->value("name", "first");
        $bindings->value("name", "second");

        $injector = Injector::create($bindings);

        $this->assertSame("second", $injector->get("name"));
    }

    public function testInjectorObservesBindingsAddedAfterConstruction(): void
    {
        $bindings = Bindings::create();
        $injector = Injector::create($bindings);

        $bindings->value("name", "module");

        $this->assertTrue($injector->has("name"));
        $this->assertSame("module", $injector->get("name"));
    }

    public function testChildResolvesTheParentReplacementAndSharesItsSingleton(): void
    {
        $bindings = Bindings::create()->value("service", "original");
        $parent = Injector::create($bindings);
        $child = $parent->createChild();
        $bindings->factory("service", static fn(): object => new \stdClass())->singleton();

        $resolved = $child->get("service");
        $this->assertInstanceOf(\stdClass::class, $resolved);
        $this->assertSame($resolved, $parent->get("service"));
        $this->assertSame("child", $parent->createChild([Provider::value("service", "child")])->get("service"));
    }

    public function testBindingsCanRegisterTypeFactories(): void
    {
        $bindings = Bindings::create()
            ->value(DiRequest::class, new DiRequest(["name" => "Atom"]))
            ->addTypeFactory(TypeFactory::match(
                fn(TypeInfo $type): bool => $type->hasAttribute(DiDto::class),
                function (string $className, Injector $injector, InjectionContext $context): object {
                    $request = $injector->get(DiRequest::class, $context);
                    return new $className($request->body["name"] ?? "");
                }
            ));

        $dto = Injector::create($bindings)->get(DiCreateUserDto::class);

        $this->assertSame("Atom", $dto->name);
    }

    public function testResolvesValueProviderByInjectAttribute(): void
    {
        $injector = Injector::create([
            Provider::value("config", ["name" => "Atom"]),
        ]);

        $service = $injector->instantiate(DiConfiguredService::class);

        $this->assertSame("Atom", $service->config["name"]);
    }

    public function testChildInjectorOverridesParentProvider(): void
    {
        $parent = Injector::create([
            Provider::value("name", "parent"),
        ]);

        $child = $parent->createChild([
            Provider::value("name", "child"),
        ]);

        $this->assertSame("parent", $parent->get("name"));
        $this->assertSame("child", $child->get("name"));
    }

    public function testRejectedSingletonDoesNotConstructTheScopedServiceOrPoisonTheContext(): void
    {
        $calls = 0;
        $bindings = Bindings::create();
        $bindings->factory("scoped", static function () use (&$calls): object {
            $calls++;
            return new \stdClass();
        })->scoped();
        $bindings->setProvider(Provider::existing("singleton", "scoped")->singleton());
        $injector = Injector::create($bindings);
        $context = new InjectionContext();

        try {
            $injector->get("singleton", $context);
            $this->fail("Expected singleton resolution to fail.");
        } catch (ScopedDependencyException $exception) {
            $this->assertStringContainsString("singleton -> scoped", $exception->getMessage());
            self::assertSame(["singleton", "scoped"], $exception->resolutionPath);
        }
        $this->assertSame(0, $calls);
        $this->assertSame([], $context->resolvingPath());
        $this->assertInstanceOf(\stdClass::class, $injector->get("scoped", $context));
        $this->assertSame(1, $calls);
    }

    public function testScopedProviderIsReusedInsideSameContext(): void
    {
        $injector = Injector::create([
            Provider::type(DiRequestState::class)->scoped(),
            Provider::type(DiController::class),
        ]);
        $context = new InjectionContext();

        $controller = $injector->get(DiController::class, $context);
        $methodState = $injector->invoke([$controller, "handle"], context: $context);

        $this->assertSame($controller->state, $methodState);
    }

    public function testContextInstanceCanBeResolvedWithoutProvider(): void
    {
        $injector = Injector::create();
        $context = new InjectionContext();
        $request = new DiRequest(["name" => "Context"]);
        $context->set(DiRequest::class, $request);

        $this->assertSame($request, $injector->get(DiRequest::class, $context));
        $this->assertSame($request, $injector->invoke(
            fn(DiRequest $request): DiRequest => $request,
            context: $context
        ));
    }

    public function testScopedProviderCreatesNewInstanceForDifferentContext(): void
    {
        $injector = Injector::create([
            Provider::type(DiRequestState::class)->scoped(),
        ]);

        $first = $injector->get(DiRequestState::class, new InjectionContext());
        $second = $injector->get(DiRequestState::class, new InjectionContext());

        $this->assertNotSame($first, $second);
    }

    public function testSingletonProviderIsSharedAcrossContexts(): void
    {
        $injector = Injector::create([
            Provider::type(DiRequestState::class, lifetime: ProviderLifetime::Singleton),
        ]);

        $first = $injector->get(DiRequestState::class, new InjectionContext());
        $second = $injector->get(DiRequestState::class, new InjectionContext());

        $this->assertSame($first, $second);
    }

    public function testFactoryProviderReceivesInjectorAndContext(): void
    {
        $injector = Injector::create([
            Provider::value("prefix", "atom"),
            Provider::factory("name", function (Injector $injector, InjectionContext $context): string {
                return $injector->get("prefix", $context) . "-framework";
            }),
        ]);

        $this->assertSame("atom-framework", $injector->get("name"));
    }

    public function testExistingProviderAliasesAnotherToken(): void
    {
        $injector = Injector::create([
            Provider::value("primary", "value"),
            Provider::existing("alias", "primary"),
        ]);

        $this->assertSame("value", $injector->get("alias"));
    }

    public function testTypeFactoryCreatesMatchingUnregisteredType(): void
    {
        $injector = Injector::create([
            Provider::value(DiRequest::class, new DiRequest(["name" => "Atom"])),
        ]);
        $injector->addTypeFactory(TypeFactory::match(
            fn(TypeInfo $type): bool => $type->hasAttribute(DiDto::class),
            function (string $className, Injector $injector, InjectionContext $context): object {
                $request = $injector->get(DiRequest::class, $context);
                return new $className($request->body["name"] ?? "");
            }
        ));

        $dto = $injector->get(DiCreateUserDto::class);

        $this->assertInstanceOf(DiCreateUserDto::class, $dto);
        $this->assertSame("Atom", $dto->name);
    }

    public function testExplicitProviderWinsOverTypeFactory(): void
    {
        $injector = Injector::create([
            Provider::value(DiCreateUserDto::class, new DiCreateUserDto("Explicit")),
            Provider::value(DiRequest::class, new DiRequest(["name" => "Factory"])),
        ]);
        $injector->addTypeFactory(TypeFactory::match(
            fn(TypeInfo $type): bool => $type->hasAttribute(DiDto::class),
            function (string $className, Injector $injector, InjectionContext $context): object {
                $request = $injector->get(DiRequest::class, $context);
                return new $className($request->body["name"] ?? "");
            }
        ));

        $dto = $injector->get(DiCreateUserDto::class);

        $this->assertSame("Explicit", $dto->name);
    }

    public function testTypeFactoriesAreInheritedByChildInjectors(): void
    {
        $parent = Injector::create();
        $parent->addTypeFactory(TypeFactory::match(
            fn(TypeInfo $type): bool => $type->hasAttribute(DiDto::class),
            function (string $className, Injector $injector, InjectionContext $context): object {
                $request = $injector->get(DiRequest::class, $context);
                return new $className($request->body["name"] ?? "");
            }
        ));
        $child = $parent->createChild([
            Provider::value(DiRequest::class, new DiRequest(["name" => "Child"])),
        ]);

        $dto = $child->get(DiCreateUserDto::class);

        $this->assertSame("Child", $dto->name);
    }

    public function testUnregisteredNormalClassStillAutowiresWithoutTypeFactory(): void
    {
        $injector = Injector::create([
            Provider::type(DiDatabaseInterface::class, DiDatabase::class),
        ]);

        $repository = $injector->get(DiRepository::class);

        $this->assertInstanceOf(DiRepository::class, $repository);
    }

    public function testDetectsCircularDependencies(): void
    {
        $injector = Injector::create();

        $this->expectException(CircularDependencyException::class);
        $this->expectExceptionMessage(DiCircularA::class . " -> " . DiCircularB::class . " -> " . DiCircularA::class);

        $injector->get(DiCircularA::class);
    }

    public function testMissingProviderMessageIncludesParameterAndResolutionPath(): void
    {
        $injector = Injector::create();

        try {
            $injector->get(DiRepository::class);
            $this->fail("Expected dependency resolution to fail.");
        } catch (DependencyResolutionException $exception) {
            $this->assertStringContainsString("DiRepository::__construct", $exception->getMessage());
            $this->assertStringContainsString("database", $exception->getMessage());
            $this->assertStringContainsString(DiDatabaseInterface::class, $exception->getMessage());
            $this->assertStringContainsString("Resolution path", $exception->getMessage());
        }
    }

    public function testDirectConstructionIncludesEveryServiceAndOnlyOnePath(): void
    {
        $context = new InjectionContext();
        try {
            Injector::create()->instantiate(DiReport::class, context: $context);
            self::fail("Missing database binding should fail.");
        } catch (DependencyResolutionException $failure) {
            self::assertSame([DiReport::class, DiRepository::class, DiDatabaseInterface::class], $failure->resolutionPath);
            self::assertStringContainsString(implode(" -> ", $failure->resolutionPath), $failure->getMessage());
            self::assertSame(1, substr_count($failure->getMessage(), "Resolution path:"));
            self::assertSame([], $context->resolvingPath());
        }
    }

    public function testInvokedMethodPreservesCycleAndScopeFailures(): void
    {
        $injector = Injector::create([
            Provider::existing("singleton", "request")->singleton(),
            Provider::type("request", DiRequestState::class)->scoped(),
        ]);
        try {
            $injector->invoke(static fn(DiCircularA $first) => $first);
            self::fail("Expected a circular dependency.");
        } catch (CircularDependencyException $failure) {
            self::assertSame([DiCircularA::class, DiCircularB::class, DiCircularA::class], array_slice($failure->resolutionPath, 1));
        }
        try {
            $injector->invoke(static fn(#[Inject("singleton")] object $item) => $item);
            self::fail("Expected a scoped dependency failure.");
        } catch (ScopedDependencyException $failure) {
            self::assertSame(["singleton", "request"], array_slice($failure->resolutionPath, 1));
        }
    }

    public function testInvokedMethodIncludesAliasFactoryAndExplicitInjectionToken(): void
    {
        $injector = Injector::create([
            Provider::existing("report", "factory"),
            Provider::factory("factory", static fn(Injector $di) => $di->get(DiConfiguredService::class)),
        ]);
        try {
            $injector->invoke([DiReport::class, "show"]);
            self::fail("Missing config should fail.");
        } catch (DependencyResolutionException $failure) {
            self::assertSame([
                DiReport::class . "::show", "report", "factory", DiConfiguredService::class, "config",
            ], $failure->resolutionPath);
        }
    }

    public function testScalarFailureNamesTheParameter(): void
    {
        try {
            Injector::create()->get(DiCreateUserDto::class);
            self::fail("Required scalar should fail.");
        } catch (DependencyResolutionException $failure) {
            self::assertSame([DiCreateUserDto::class, '$name'], $failure->resolutionPath);
        }
    }

    public function testNullableTypedDependencyResolvesToNullWhenProviderIsMissing(): void
    {
        $injector = Injector::create();

        $service = $injector->get(DiOptionalService::class);

        $this->assertNull($service->database);
    }

    #[TestWith([DiRepository::class], "required dependency")]
    #[TestWith([DiOptionalService::class], "nullable dependency")]
    public function testUnrecoverableDependencyFailurePropagatesUnchanged(string $consumer): void
    {
        $failure = new class("The provider rejected its input.") extends UnrecoverableDependencyException {};
        $injector = Injector::create([
            Provider::factory(DiDatabaseInterface::class, static fn(): never => throw $failure),
        ]);

        try {
            $injector->get($consumer);
            self::fail("Expected the factory failure to propagate.");
        } catch (UnrecoverableDependencyException $exception) {
            self::assertSame($failure, $exception);
        }
    }
}

interface DiDatabaseInterface
{
}

final class DiDatabase implements DiDatabaseInterface
{
}

final readonly class DiRepository
{
    public function __construct(public DiDatabaseInterface $database)
    {
    }
}

final readonly class DiReport
{
    public function __construct(public DiRepository $repository) {}

    public static function show(#[Inject("report")] object $report): object
    {
        return $report;
    }
}

final readonly class DiOptionalService
{
    public function __construct(public ?DiDatabaseInterface $database)
    {
    }
}

final readonly class DiCircularA
{
    public function __construct(public DiCircularB $dependency)
    {
    }
}

final readonly class DiCircularB
{
    public function __construct(public DiCircularA $dependency)
    {
    }
}

#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class DiDto
{
}

final readonly class DiRequest
{
    public function __construct(public array $body)
    {
    }
}

#[DiDto]
final readonly class DiCreateUserDto
{
    public function __construct(public string $name)
    {
    }
}

final readonly class DiConfiguredService
{
    public function __construct(
        #[Inject("config")]
        public array $config
    ) {
    }
}

final class DiRequestState
{
}

final readonly class DiController
{
    public function __construct(public DiRequestState $state)
    {
    }

    public function handle(DiRequestState $state): DiRequestState
    {
        return $state;
    }
}

final readonly class DiDefaultObject
{
    public function __construct(public ?object $value = new DiRequestState())
    {
    }
}
