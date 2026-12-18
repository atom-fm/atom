<?php

declare(strict_types=1);

namespace Atom\Tests\Page;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\JsonStateSerializer;
use Atom\Page\PageAction;
use Atom\Page\PageActionDispatcher;
use Atom\Page\PageActionParser;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Page\UriBindings;
use PHPUnit\Framework\TestCase;

final class StandalonePageRuntimeTest extends TestCase
{
    public function testDispatchesOnAPlainModelAndCarriesStateAcrossRequests(): void
    {
        $model = $this->model();
        $dispatcher = new PageActionDispatcher();
        $parser = new PageActionParser();
        $dispatcher->dispatch($model, $parser->parse("change(3)"), "POST");

        $serializer = new JsonStateSerializer();
        $next = $this->model();
        $serializer->deserialize($next, $serializer->serialize($model));
        $dispatcher->dispatch($next, $parser->parse("change(2)"), "POST");

        self::assertSame(6, $next->quantity);
        $this->expectException(InvalidPageActionInputException::class);
        $dispatcher->dispatch($next, $parser->parse("reset"), "POST");
    }

    public function testCollectsUriValuesAndDefaultsForTheHostRouter(): void
    {
        $bindings = new UriBindings();
        $model = $this->model();

        self::assertTrue($bindings->hasBindings($model));
        self::assertSame(
            ["values" => ["id" => 5, "order" => "price"], "defaults" => ["order" => "name"]],
            $bindings->collect($model, ["id" => 5], ["sort" => "price"])
        );
    }

    private function model(): object
    {
        return new class {
            #[State]
            public int $quantity = 1;

            #[Uri("order")]
            public string $sort = "name";

            #[PageAction("change")]
            public function increment(int $amount): void
            {
                $this->quantity += $amount;
            }

            public function reset(): void
            {
                $this->quantity = 1;
            }
        };
    }
}
