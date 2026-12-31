<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\JsonStateSerializer;
use Atom\Page\PageAction;
use Atom\Page\PageActionCall;
use Atom\Page\PageActionDispatcher;
use Atom\Page\PageActionException;
use Atom\Page\PageActionInvokerInterface;
use Atom\Page\PageActionParser;
use Atom\Page\State;
use Atom\Page\StateSerializerInterface;
use Atom\Page\Uri;
use Atom\Page\UriBindings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionProperty;
use stdClass;

final class PageRuntimeTest extends TestCase
{
    public function testRequiresOnlyPhpAtRuntime(): void
    {
        $manifest = json_decode(file_get_contents(dirname(__DIR__) . "/composer.json"), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(["php"], array_keys($manifest["require"]));
    }

    public function testCollectsUriAliasesDefaultsAndOverrides(): void
    {
        $model = new Catalogue();
        $model->sort = SortOrder::Price;
        $bindings = new UriBindings();

        self::assertFalse($bindings->hasBindings(new Quantity()));
        self::assertTrue($bindings->hasBindings($model));
        self::assertSame(
            ["values" => ["id" => 5, "order" => "price"], "defaults" => ["order" => "name"]],
            $bindings->collect($model, ["id" => 5])
        );
        self::assertSame("name", $bindings->collect($model, overrides: ["sort" => SortOrder::Name])["values"]["order"]);

        $this->expectException(PageActionException::class);
        $bindings->collect($model, overrides: ["unknown" => 1]);
    }

    public function testPreservesWireFormatAndRestoresMarkedState(): void
    {
        $serializer = new JsonStateSerializer();
        self::assertInstanceOf(StateSerializerInterface::class, $serializer);
        $source = new Quantity();
        $source->value = 4;
        $source->label = "Source";
        $state = $serializer->serialize($source);
        self::assertSame("eyJ2YWx1ZSI6NH0", $state);

        $model = new Quantity();
        $serializer->deserialize($model, $state);
        self::assertSame(4, $model->value);
        self::assertSame("Default", $model->label);
        $serializer->deserialize($model, "%%invalid%%");
        self::assertSame(4, $model->value);
        self::assertSame("", $serializer->serialize(new stdClass()));
    }

    public function testRawJsonUsesTheSameMarkedPropertiesAndRestoresTypedValues(): void
    {
        $serializer = new JsonStateSerializer();
        $source = new NestedPage();
        $source->catalogue->quantity->increment(3);
        $source->catalogue->sort = SortOrder::Price;
        $json = $serializer->serializeJson($source);
        self::assertSame($serializer->serialize($source), rtrim(strtr(base64_encode($json), "+/", "-_"), "="));
        self::assertSame("", $serializer->serializeJson(new stdClass()));

        $target = new NestedPage();
        $serializer->deserializeJson($target, $json);
        self::assertSame(4, $target->catalogue->quantity->value);
        self::assertSame(SortOrder::Price, $target->catalogue->sort);
    }

    public function testRestoresTypedGrandchildAndKeepsInitializedObjects(): void
    {
        $serializer = new JsonStateSerializer();
        $source = new NestedPage();
        $source->catalogue->quantity->increment(4);
        $source->catalogue->sort = SortOrder::Price;
        $source->catalogue->optional = new Quantity();
        $source->catalogue->optional->label = "Saved";
        $target = new NestedPage();
        $quantity = $target->catalogue->quantity;
        $serializer->deserialize($target, $serializer->serialize($source));
        self::assertSame($quantity, $target->catalogue->quantity);
        self::assertSame(5, $quantity->value);
        self::assertSame(SortOrder::Price, $target->catalogue->sort);
        self::assertSame("Saved", $target->catalogue->optional?->label);
    }

    public function testRestoresNestedStateIntoExistingObject(): void
    {
        $serializer = new JsonStateSerializer();
        $source = new Catalogue();
        $source->quantity->increment(3);
        $target = new Catalogue();
        $existing = $target->quantity;

        $serializer->deserialize($target, $serializer->serialize($source));
        self::assertSame($existing, $target->quantity);
        self::assertSame(4, $target->quantity->value);
    }

    public function testDispatchesMarkedActionOnNestedObject(): void
    {
        $dispatcher = new PageActionDispatcher();
        $model = new Catalogue();
        $invocation = $dispatcher->dispatch($model, (new PageActionParser())->parse("quantity.add(3)"), "POST");

        self::assertNotNull($invocation);
        self::assertSame($model->quantity, $invocation->target);
        self::assertSame("increment", $invocation->method->getName());
        self::assertSame(4, $invocation->result);
        self::assertSame(4, $model->quantity->value);
    }

    #[DataProvider("unavailableActions")]
    public function testRejectsUnavailableAction(string $expression, string $method): void
    {
        $dispatcher = new PageActionDispatcher();

        $this->expectException(InvalidPageActionInputException::class);
        $dispatcher->dispatch(new Catalogue(), (new PageActionParser())->parse($expression), $method);
    }

    public static function unavailableActions(): iterable
    {
        yield "unmarked action" => ["quantity.reset", "POST"];
        yield "missing argument" => ["quantity.add()", "POST"];
        yield "extra argument" => ["quantity.add(1,2)", "POST"];
        yield "missing target" => ["missing.add(2)", "POST"];
        yield "wrong HTTP method" => ["quantity.add(3)", "GET"];
    }

    public function testLetsHostSupplyActionArguments(): void
    {
        $dispatcher = new PageActionDispatcher();
        $invocation = $dispatcher->dispatch(
            new Catalogue(),
            (new PageActionParser())->parse("quantity.add(3)"),
            "POST",
            invoke: new class implements PageActionInvokerInterface {
                public function invoke(object $target, ReflectionMethod $method, PageActionCall $call): mixed
                {
                    return $method->invoke($target, $call->arguments[0] + 4);
                }
            }
        );

        self::assertSame(8, $invocation?->result);
    }

    public function testLetsHostHandleMissingTarget(): void
    {
        $dispatcher = new PageActionDispatcher();
        self::assertNull($dispatcher->dispatch(
            new Catalogue(),
            (new PageActionParser())->parse("optional.add"),
            "POST",
            missingTarget: static fn (ReflectionProperty $property, PageActionCall $call): bool =>
                $property->getName() === "optional" && $call->fullName() === "optional.add"
        ));
    }
}

enum SortOrder: string
{
    case Name = "name";
    case Price = "price";
}

final class Quantity
{
    #[State]
    public int $value = 1;

    public string $label = "Default";

    #[PageAction("add")]
    public function increment(int $amount): int
    {
        return $this->value += $amount;
    }

    public function reset(): void
    {
        $this->value = 1;
    }
}

final class Catalogue
{
    #[Uri("order")]
    public SortOrder $sort = SortOrder::Name;

    #[State]
    public Quantity $quantity;

    public ?Quantity $optional = null;

    public function __construct()
    {
        $this->quantity = new Quantity();
    }
}

final class NestedPage
{
    #[State]
    public readonly Catalogue $catalogue;

    public function __construct()
    {
        $this->catalogue = new Catalogue();
    }
}
