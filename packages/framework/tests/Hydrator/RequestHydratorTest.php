<?php

declare(strict_types=1);

namespace Atom\Tests\Hydrator;

use Atom\Api\ApiModelBuilder;
use Atom\Di\Bindings;
use Atom\Di\Injector;
use Atom\Dispatcher\DispatcherServices;
use Atom\Http\Request;
use Atom\Http\UploadedFile;
use Atom\Hydrator\Attributes\DateFormat;
use Atom\Hydrator\Attributes\Dto;
use Atom\Hydrator\Attributes\FromBody;
use Atom\Hydrator\Attributes\FromFile;
use Atom\Hydrator\Attributes\FromHeader;
use Atom\Hydrator\Attributes\FromQuery;
use Atom\Hydrator\Attributes\FromRoute;
use Atom\Hydrator\Attributes\Raw;
use Atom\Hydrator\Attributes\SourceAttributeInterface;
use Atom\Hydrator\Exception\HydrationException;
use Atom\Hydrator\HydrationContext;
use Atom\Hydrator\HydrationPlanFactory;
use Atom\Hydrator\HydrationTarget;
use Atom\Hydrator\RequestHydrator;
use Atom\Hydrator\ValueTransformerInterface;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use PHPUnit\Framework\TestCase;

final class RequestHydratorTest extends TestCase
{
    public function testSharedPageSourcesUseNativeBindingRules(): void
    {
        $input = (new RequestHydrator())->hydrate(SharedPageInput::class, new HydrationContext(
            route: ["id" => "42"],
            query: ["id" => "99", "q" => "example"],
        ));
        self::assertSame(42, $input->productId);
        self::assertSame("example", $input->search);
    }

    public function testDtoLookupsReusePlansAndKeepNonDtoClassesAvailableForHydration(): void
    {
        $plans = new HydrationPlanFactory();
        $plan = $plans->for(ConstructorWithPropertyDto::class);
        self::assertSame($plan, $plans->forDto(ConstructorWithPropertyDto::class));
        self::assertSame(["id", "address", "note"], array_column($plan->targets(), "name"));
        self::assertSame($plan->targets(), $plans->forDto(ConstructorWithPropertyDto::class)->targets());

        self::assertNull($plans->forDto(InheritedInput::class));
        $input = $plans->for(InheritedInput::class);
        self::assertNull($plans->forDto(InheritedInput::class));
        self::assertSame(["name", "id"], array_column($input->targets(), "name"));
        self::assertSame(["id"], array_column($plans->for(BaseInput::class)->targets(), "name"));
    }

    public function testHydratesVirtualSettersAndSkipsComputedGetters(): void
    {
        $plans = new HydrationPlanFactory();
        $dto = (new RequestHydrator($plans))->hydrate(HookedInput::class, new HydrationContext(
            body: ["alias" => "Atom"]
        ));

        self::assertSame("ATOM", $dto->displayName);
        self::assertSame(["name", "alias"], array_column($plans->forDto(HookedInput::class)->targets(), "name"));
    }

    public function testSharedPlansDoNotShareTransformerStateOrObjectDefaults(): void
    {
        $bindings = Bindings::create();
        (new DispatcherServices())->register($bindings);
        $injector = new Injector($bindings);
        $plans = $injector->get(HydrationPlanFactory::class);
        self::assertSame($plans, $injector->get(HydrationPlanFactory::class));
        CountingSource::$instances = 0;
        CountingTransformer::$instances = 0;

        $router = new Router();
        $router->add(RouteEntry::post("/input", static fn(SharedPlanInput $input): string => $input->name)->api());
        $catalog = $injector->get(ApiModelBuilder::class)->describe($router);
        self::assertSame("alias", $catalog->endpoints[0]->requestFields[0]->sourceName);
        self::assertSame(0, CountingTransformer::$instances);

        $context = new HydrationContext(body: ["alias" => "Atom"]);
        $first = $injector->get(RequestHydrator::class)->hydrate(SharedPlanInput::class, $context);
        $second = $injector->get(RequestHydrator::class)->hydrate(SharedPlanInput::class, $context);
        self::assertSame(1, CountingSource::$instances);
        self::assertSame("Atom1", $first->name);
        self::assertSame("Atom1", $second->name);
        self::assertNotSame($first->state, $second->state);
    }

    public function testHydratesDtoPropertiesWithImplicitCoercion(): void
    {
        $hydrator = new RequestHydrator();
        $context = new HydrationContext(
            body: [
                "name" => "  Atom  ",
                "age" => "42",
                "enabled" => "yes",
                "score" => "10.5",
            ],
            query: ["invite" => ""]
        );

        $dto = $hydrator->hydrate(CreateUserDto::class, $context);

        $this->assertInstanceOf(CreateUserDto::class, $dto);
        $this->assertSame("Atom", $dto->name);
        $this->assertSame(42, $dto->age);
        $this->assertTrue($dto->enabled);
        $this->assertSame(10.5, $dto->score);
        $this->assertNull($dto->inviteCode);
    }

    public function testHydratesFromRouteHeaderAndFileSources(): void
    {
        $request = new Request(
            "POST",
            "/users/10",
            headers: ["X-Trace" => "abc"],
            files: [
                "avatar" => [
                    "name" => "avatar.png",
                    "tmp_name" => "/tmp/avatar",
                    "size" => 123,
                    "error" => UPLOAD_ERR_OK,
                    "type" => "image/png",
                ],
            ]
        );
        $context = HydrationContext::fromRequest($request, ["id" => "10"]);

        $dto = (new RequestHydrator())->hydrate(SourceDto::class, $context);

        $this->assertSame(10, $dto->id);
        $this->assertSame("abc", $dto->trace);
        $this->assertInstanceOf(UploadedFile::class, $dto->avatar);
        $this->assertSame("avatar.png", $dto->avatar->name);
    }

    public function testRawStringIsNotTrimmed(): void
    {
        $dto = (new RequestHydrator())->hydrate(RawDto::class, new HydrationContext(
            body: ["password" => "  secret  "]
        ));

        $this->assertSame("  secret  ", $dto->password);
    }

    public function testDateFormatTransformsBeforeDateCoercion(): void
    {
        $dto = (new RequestHydrator())->hydrate(DateDto::class, new HydrationContext(
            body: ["birthDate" => "24.06.2026"]
        ));

        $this->assertInstanceOf(\DateTimeImmutable::class, $dto->birthDate);
        $this->assertSame("2026-06-24", $dto->birthDate->format("Y-m-d"));
    }

    public function testDateFormatRejectsCalendarOverflowAndEmbeddedNullBytes(): void
    {
        $hydrator = new RequestHydrator();
        foreach (["29.02.2025", "31.04.2026", "29.02.20\x0024"] as $input) {
            try {
                $hydrator->hydrate(DateDto::class, new HydrationContext(body: ["birthDate" => $input]));
                self::fail("Invalid date accepted.");
            } catch (HydrationException $error) {
                self::assertSame("birthDate", $error->fieldPath);
                self::assertSame("body", $error->source);
            }
        }

        $dto = $hydrator->hydrate(DateDto::class, new HydrationContext(body: ["birthDate" => "29.02.2024"]));
        self::assertSame("2024-02-29", $dto->birthDate->format("Y-m-d"));
    }

    public function testDateCoercionRespectsMutableAndImmutableTargets(): void
    {
        $hydrator = new RequestHydrator();
        $dto = $hydrator->hydrate(MutableDateDto::class, new HydrationContext(
            body: ["created" => "24.06.2026 13:42:07.123456 +02:00"]
        ));
        self::assertInstanceOf(\DateTime::class, $dto->created);

        $copy = $hydrator->hydrate(DateDto::class, new HydrationContext(body: ["birthDate" => $dto->created]));
        $dto->created->modify("+1 day");
        self::assertSame("2026-06-24 13:42:07.123456 +02:00", $copy->birthDate->format("Y-m-d H:i:s.u P"));
    }

    public function testArrayInputCannotInitializeADateThroughNestedHydration(): void
    {
        $handler = new \ReflectionFunction(static fn(#[FromBody] \DateTimeImmutable $created) => $created);
        $target = HydrationTarget::fromParameter($handler->getParameters()[0]);
        $context = new HydrationContext(body: ["created" => []]);

        try {
            (new RequestHydrator())->bindParameter($target, $context, "create");
            self::fail("Expected an array to be rejected as a date.");
        } catch (HydrationException $error) {
            self::assertSame("created", $error->fieldPath);
            self::assertSame("body", $error->source);
        }
    }

    public function testRequiredMissingPropertyThrowsHydrationException(): void
    {
        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage(CreateUserDto::class . "::name");

        (new RequestHydrator())->hydrate(CreateUserDto::class, new HydrationContext());
    }

    public function testInvalidScalarThrowsHydrationException(): void
    {
        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage("expected int");

        (new RequestHydrator())->hydrate(CreateUserDto::class, new HydrationContext(
            body: ["name" => "Atom", "age" => "not-int"]
        ));
    }

    public function testStrictJsonIntegerErrorReportsTheBodyFieldAlias(): void
    {
        $handler = new \ReflectionFunction(static fn(#[FromBody("item_count")] int $count): int => $count);
        $target = HydrationTarget::fromParameter($handler->getParameters()[0]);
        $context = new HydrationContext(body: ["item_count" => "2"]);

        try {
            (new RequestHydrator())->bindParameter($target, $context, "create", strictJsonIntegers: true);
            self::fail("Expected a JSON string to fail strict integer binding.");
        } catch (HydrationException $exception) {
            self::assertSame("item_count", $exception->fieldPath);
            self::assertSame("body", $exception->source);
        }
    }

    public function testAutomaticSourcePreservesExplicitNullAndInputPrecedence(): void
    {
        $context = new HydrationContext(
            body: ["name" => null],
            query: ["name" => "query", "page" => 2],
            route: ["page" => 3, "id" => 4]
        );

        self::assertSame(["found" => true, "value" => null], $context->resolve("auto", "name"));
        self::assertSame(2, $context->get("auto", "page"));
        self::assertSame(4, $context->get("auto", "id"));
        self::assertSame("body", $context->sourceFor("auto", "missing"));
        self::assertSame(["found" => false, "value" => null], $context->resolve("auto", "missing"));
    }

    public function testBindingErrorReportsTheSelectedSourceWhenInputNamesOverlap(): void
    {
        $method = new \ReflectionFunction(static fn(int $id): int => $id);
        $target = HydrationTarget::fromParameter($method->getParameters()[0]);
        $context = new HydrationContext(body: ["id" => 1], query: ["id" => "2"], route: ["id" => "invalid"]);

        try {
            (new RequestHydrator())->bindParameter($target, $context, "show", fallbackSource: "route");
            self::fail("Expected the invalid route parameter to fail binding.");
        } catch (HydrationException $exception) {
            self::assertSame("id", $exception->fieldPath);
            self::assertSame("route", $exception->source);
        }
    }

    public function testHydrationTargetCanRepresentParameters(): void
    {
        $method = new \ReflectionMethod(ParameterTargetExample::class, "handle");
        $target = HydrationTarget::fromParameter($method->getParameters()[0]);

        $this->assertSame("id", $target->name);
        $this->assertSame("int", $target->typeName);
        $this->assertTrue($target->isBuiltin);
        $this->assertFalse($target->allowsNull);
        $this->assertSame("route", $target->source);
        $this->assertSame("userId", $target->sourceName);
    }

    public function testHydratesReadonlyConstructorDtoFromMultipleSources(): void
    {
        $request = new Request("POST", "/users", headers: ["X-Trace" => "trace-1"]);
        $dto = (new RequestHydrator())->hydrate(ReadonlyUserDto::class, new HydrationContext(
            body: ["full_name" => "  Atom  ", "enabled" => "yes"],
            query: ["page" => "3"],
            request: $request
        ));

        $this->assertSame("Atom", $dto->name);
        $this->assertSame(3, $dto->page);
        $this->assertTrue($dto->enabled);
        $this->assertSame("trace-1", $dto->trace);
    }

    public function testConstructorDefaultsApplyOnlyWhenInputIsMissing(): void
    {
        $hydrator = new RequestHydrator();
        $missing = $hydrator->hydrate(NullableDefaultDto::class, new HydrationContext());
        $explicitNull = $hydrator->hydrate(NullableDefaultDto::class, new HydrationContext(
            body: ["nickname" => null]
        ));

        $this->assertSame("anonymous", $missing->nickname);
        $this->assertNull($explicitNull->nickname);
    }

    public function testHydratesBackedAndUnitEnums(): void
    {
        $dto = (new RequestHydrator())->hydrate(EnumDto::class, new HydrationContext(body: [
            "role" => "admin",
            "priority" => "2",
            "state" => "Active",
        ]));

        $this->assertSame(HydratorRole::Admin, $dto->role);
        $this->assertSame(HydratorPriority::High, $dto->priority);
        $this->assertSame(HydratorState::Active, $dto->state);
    }

    public function testArrayInputForUnitEnumReportsTheInvalidField(): void
    {
        try {
            (new RequestHydrator())->hydrate(EnumDto::class, new HydrationContext(body: [
                "role" => "admin",
                "priority" => "2",
                "state" => ["Active"],
            ]));
            self::fail("Expected an invalid enum value.");
        } catch (HydrationException $error) {
            self::assertSame("state", $error->fieldPath);
            self::assertSame("body", $error->source);
        }
    }

    public function testInvalidEnumValueThrowsHydrationException(): void
    {
        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage(HydratorRole::class);

        (new RequestHydrator())->hydrate(EnumDto::class, new HydrationContext(body: [
            "role" => "owner",
            "priority" => "2",
            "state" => "Active",
        ]));
    }

    public function testHydratesNestedConstructorDtoAndRemainingWritableProperties(): void
    {
        $dto = (new RequestHydrator())->hydrate(ConstructorWithPropertyDto::class, new HydrationContext(body: [
            "id" => "42",
            "address" => ["city" => "  Sarajevo  ", "postalCode" => "71000"],
            "note" => "  ready  ",
        ]));

        $this->assertSame(42, $dto->id);
        $this->assertSame("Sarajevo", $dto->address->city);
        $this->assertSame(71000, $dto->address->postalCode);
        $this->assertSame("ready", $dto->note);
    }

    public function testConstructorParameterTransformerRunsBeforeCoercion(): void
    {
        $dto = (new RequestHydrator())->hydrate(ConstructorDateDto::class, new HydrationContext(
            body: ["created" => "15.07.2026"]
        ));

        $this->assertSame("2026-07-15", $dto->created->format("Y-m-d"));
    }

    public function testMissingRequiredConstructorParameterThrowsHydrationException(): void
    {
        $this->expectException(HydrationException::class);
        $this->expectExceptionMessage(ReadonlyUserDto::class . "::name");

        (new RequestHydrator())->hydrate(ReadonlyUserDto::class, new HydrationContext());
    }

}

#[Dto]
final class CreateUserDto
{
    #[FromBody]
    public string $name;

    #[FromBody]
    public int $age;

    #[FromBody]
    public bool $enabled = false;

    #[FromBody]
    public float $score = 0;

    #[FromQuery("invite")]
    public ?string $inviteCode = null;
}

#[Dto]
final class SourceDto
{
    #[FromRoute]
    public int $id;

    #[FromHeader("X-Trace")]
    public string $trace;

    #[FromFile]
    public UploadedFile $avatar;
}

#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class CountingSource implements SourceAttributeInterface
{
    public static int $instances = 0;

    public function __construct()
    {
        self::$instances++;
    }

    public function source(): string
    {
        return "body";
    }

    public function name(): string
    {
        return "alias";
    }
}

#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class CountingTransformer implements ValueTransformerInterface
{
    public static int $instances = 0;
    private int $calls = 0;

    public function __construct()
    {
        self::$instances++;
    }

    public function transform(mixed $value): string
    {
        return $value . ++$this->calls;
    }
}

#[Dto]
final readonly class SharedPlanInput
{
    public function __construct(
        #[CountingSource, CountingTransformer] public string $name,
        public \stdClass $state = new \stdClass()
    ) {
    }
}

#[Dto]
final class RawDto
{
    #[FromBody]
    #[Raw]
    public string $password;
}

#[Dto]
final class DateDto
{
    #[FromBody]
    #[DateFormat("d.m.Y")]
    public \DateTimeImmutable $birthDate;
}

final class ParameterTargetExample
{
    public function handle(#[FromRoute("userId")] int $id): void
    {
    }
}

#[Dto]
final readonly class ReadonlyUserDto
{
    public function __construct(
        #[FromBody("full_name")]
        public string $name,
        #[FromQuery]
        public int $page = 1,
        #[FromBody]
        public bool $enabled = false,
        #[FromHeader("X-Trace")]
        public ?string $trace = null
    ) {
    }
}

#[Dto]
final readonly class NullableDefaultDto
{
    public function __construct(public ?string $nickname = "anonymous")
    {
    }
}

enum HydratorRole: string
{
    case Member = "member";
    case Admin = "admin";
}

enum HydratorPriority: int
{
    case Normal = 1;
    case High = 2;
}

enum HydratorState
{
    case Active;
    case Disabled;
}

#[Dto]
final readonly class EnumDto
{
    public function __construct(
        public HydratorRole $role,
        public HydratorPriority $priority,
        public HydratorState $state
    ) {
    }
}

#[Dto]
final readonly class NestedAddressDto
{
    public function __construct(public string $city, public int $postalCode)
    {
    }
}

#[Dto]
final class ConstructorWithPropertyDto
{
    public string $note = "";

    public function __construct(public readonly int $id, public readonly NestedAddressDto $address)
    {
    }
}

#[Dto]
final readonly class MutableDateDto
{
    public function __construct(
        #[DateFormat("d.m.Y H:i:s.u P")]
        public \DateTime $created
    ) {}
}

#[Dto]
final readonly class ConstructorDateDto
{
    public function __construct(
        #[DateFormat("d.m.Y")]
        public \DateTimeImmutable $created
    ) {
    }
}

#[Dto]
final class HookedInput
{
    public string $name = "";
    public string $alias {
        set => $this->name = $value;
    }
    public string $displayName {
        get => strtoupper($this->name);
    }
}

class BaseInput
{
    public function __construct(public int $id) {}
}

final class InheritedInput extends BaseInput
{
    public function __construct(public string $name) {}
}

final class SharedPageInput
{
    #[\Atom\Page\FromRoute("id")]
    public int $productId;

    #[\Atom\Page\FromQuery("q")]
    public string $search;
}
