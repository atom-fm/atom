<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageAction;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Atom\Page\State;
use Atom\Page\Uri;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use TypeError;

final class PageLifecycleTest extends TestCase
{
    private ?string $state = null;

    private function request(string $method, mixed $action): object|string
    {
        $page = new CartPage();
        return (new PageLifecycle($page))->run(
            new PageRequest($method, $action),
            $this->state,
            stdClass::class,
            fn() => (string) $page->cart->quantity,
            function (?string $state): void {
                $this->state = $state;
            },
        );
    }

    public function testRestoresBeforeNestedDispatchAndPersistsAcrossRedirects(): void
    {
        self::assertSame("0", $this->request("GET", "cart.add(99)"));
        self::assertSame("2", $this->request("POST", "cart.add(2)"));
        $response = $this->request("POST", 'cart.add(3, "checkout, now")');
        self::assertInstanceOf(stdClass::class, $response);
        self::assertSame("checkout, now", $response->label);
        self::assertSame("5", $this->request("HEAD", "cart.add(99)"));
        self::assertSame("0", $this->request("POST", "reset(0)"));
    }

    public function testIdentityIncludesUriAndOptionalScope(): void
    {
        $page = new CartPage();
        $key = (new PageLifecycle($page))->key;
        self::assertSame($key, (new PageLifecycle(new CartPage()))->key);
        self::assertNotSame($key, (new PageLifecycle($page, "edit"))->key);
        $page->id++;
        self::assertNotSame($key, (new PageLifecycle($page))->key);
    }

    #[DataProvider("invalidCalls")]
    public function testRejectsBadInputBeforePersistence(mixed $action): void
    {
        $this->expectException(InvalidPageActionInputException::class);
        try {
            $this->request("POST", $action);
        } finally {
            self::assertNull($this->state);
        }
    }

    public static function invalidCalls(): iterable
    {
        foreach ([null, [], "cart.add()", 'cart.add("2")', "cart.add(1, true)", "cart.add(1,,2)",
            "cart.add(1, null, 2)", "cart.hidden", "privateCart.add(1)", "missing.add(2)"] as $action) {
            yield [$action];
        }
    }

    public function testActionBugsAreNotReportedAsInputErrors(): void
    {
        $this->expectException(TypeError::class);
        $this->request("POST", "broken");
    }

    public function testRejectsForeignResponses(): void
    {
        $this->expectException(LogicException::class);
        $this->request("POST", "foreign");
    }
}

final class CartPage
{
    #[Uri]
    public int $id = 1;

    #[State]
    public Cart $cart;

    private Cart $privateCart;

    public function __construct()
    {
        $this->privateCart = $this->cart = new Cart();
    }

    #[PageAction]
    public function reset(int $quantity): void
    {
        $this->cart->quantity = $quantity;
    }

    #[PageAction]
    public function foreign(): string
    {
        return "invalid";
    }

    #[PageAction]
    public function broken(): void
    {
        $this->reset("invalid");
    }
}

final class Cart
{
    public int $quantity = 0;

    #[PageAction]
    public function add(int $quantity, ?string $label = null): ?stdClass
    {
        $this->quantity += $quantity;
        return $label === null ? null : (object) ["label" => $label];
    }

    public function hidden(): void {}
}
