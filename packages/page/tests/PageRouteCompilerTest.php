<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\FromQuery;
use Atom\Page\FromRoute;
use Atom\Page\InvalidPageParameterException;
use Atom\Page\PageAction;
use Atom\Page\PageDescriptor;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Atom\Page\PageRouteCompiler;
use Atom\Page\State;
use Atom\Page\Uri;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class PageRouteCompilerTest extends TestCase
{
    public function testStaticRouteKeepsDefaultsAndIgnoresQueryId(): void
    {
        [$new, $edit] = (new PageRouteCompiler())->compile([
            new PageDescriptor("/items/{id}", BoundArticle::class),
            new PageDescriptor("/items/new", BoundArticle::class, actions: false),
        ]);
        self::assertSame([], $new->actionMethods);
        self::assertSame(["POST"], $edit->actionMethods);
        self::assertSame(["id" => "int"], $edit->placeholders);
        $page = new BoundArticle();
        $new->parameters($page, [], ["id" => "8", "q" => "needle"])->bind($page);
        self::assertNull($page->itemId);
        self::assertSame("needle", $page->search);
        self::assertSame(1, $page->number);
    }

    public function testRestoresThenBindsThenInitializesBeforeAction(): void
    {
        [$plan] = (new PageRouteCompiler())->compile([new PageDescriptor("/items/{id}", BoundArticle::class)]);
        $state = null;
        foreach (["POST", "GET"] as $method) {
            $page = new BoundArticle();
            $parameters = $plan->parameters($page, ["id" => "7"], ["id" => "8", "p" => "2"]);
            $lifecycle = new PageLifecycle($page, parameters: $parameters);
            $other = new PageLifecycle($page, parameters: $plan->parameters($page, ["id" => "8"], ["p" => "2"]));
            self::assertNotSame($lifecycle->key, $other->key);
            $result = $lifecycle->run(
                new PageRequest($method, "advance"),
                $state,
                stdClass::class,
                fn() => $page->heading,
                function (?string $next) use (&$state): void { $state = $next; },
                initialize: $page->init(...),
            );
            self::assertSame($method === "POST" ? "7:2:0" : "7:2:1", $result);
        }
    }

    public function testUriUsesAliasesAndPreservesReadOnlyInputs(): void
    {
        [$route] = (new PageRouteCompiler())->compile([new PageDescriptor("/items/{id}", BoundArticle::class)]);
        $page = new BoundArticle();
        $parameters = $route->parameters($page, ["id" => "7"], ["p" => "2", "q" => "a&b"]);
        $parameters->bind($page);
        $page->itemId = 9;
        $page->number = 3;
        self::assertSame(["id" => 7, "p" => 2, "q" => "a&b"], $parameters->urlValues($page));
        self::assertSame(["id" => 7, "p" => 2], $parameters->urlValues($page, ["search" => ""]));
        self::assertSame("a&b", $page->search);
        $this->expectException(\Atom\Page\PageActionException::class);
        $parameters->urlValues($page, ["id" => 9]);
    }

    public static function invalidRoutes(): iterable
    {
        yield [["/items/{missing}"]];
        yield [["/items/{id}/{id}"]];
        yield [["/items/{id}", "/items/{q}"]];
        yield [["/items/{p}"]];
        yield [["/items/{id"]];
    }

    #[DataProvider("invalidRoutes")]
    public function testRejectsInvalidRoutes(array $paths): void
    {
        $this->expectException(PageDiscoveryException::class);
        (new PageRouteCompiler())->compile(array_map(
            static fn(string $path) => new PageDescriptor($path, BoundArticle::class), $paths,
        ));
    }

    public static function invalidInput(): iterable
    {
        yield [[], ["id" => "2"]];
        yield [["id" => "9223372036854775808"], []];
        yield [["id" => "2"], ["p" => ["3"]]];
        yield [["id" => "2"], ["p" => "2.5"]];
    }

    #[DataProvider("invalidInput")]
    public function testRejectsInvalidInputs(array $path, array $query): void
    {
        [$route] = (new PageRouteCompiler())->compile([new PageDescriptor("/items/{id}", BoundArticle::class)]);
        $this->expectException(InvalidPageParameterException::class);
        $route->parameters(new BoundArticle(), $path, $query);
    }
}

final class BoundArticle
{
    #[FromRoute("id")]
    public ?int $itemId = null;

    #[FromQuery("p")]
    public int $number = 1;

    #[Uri("q")]
    public string $search = "";

    #[State]
    public int $step = 0;

    public string $heading;

    public function init(): void
    {
        $this->heading = "{$this->itemId}:{$this->number}:{$this->step}";
    }

    #[PageAction]
    public function advance(): void
    {
        ++$this->step;
    }
}
