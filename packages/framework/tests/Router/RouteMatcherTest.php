<?php

declare(strict_types=1);

namespace Atom\Tests\Router;

use Atom\Router\RouteAction;
use Atom\Router\RouteEntry;
use Atom\Router\RouteMatcher;
use Atom\Router\Router;
use PHPUnit\Framework\TestCase;

final class RouteMatcherTest extends TestCase
{
    public function testMatcherFindsStaticRoute(): void
    {
        $route = RouteEntry::create("GET", "/health", RouteAction::closure(fn () => "ok"));
        $router = new Router();
        $router->add($route);

        $result = (new RouteMatcher($router))->match("GET", "/health");

        $this->assertTrue($result->isFound());
        $this->assertSame($route, $result->matchedRoute->getRouteEntry());
    }

    public function testMatcherFindsRouteWithParams(): void
    {
        $route = RouteEntry::create("GET", "/users/{id}", RouteAction::closure(fn () => []));
        $router = new Router("/api");
        $router->add($route);

        $result = (new RouteMatcher($router))->match("GET", "/api/users/42", ["tab" => "profile"]);

        $this->assertTrue($result->isFound());
        $this->assertSame($route, $result->matchedRoute->getRouteEntry());
        $this->assertSame(["id" => "42"], $result->matchedRoute->getRouteParams());
        $this->assertSame(["tab" => "profile"], $result->matchedRoute->getQueryParams());
        $this->assertSame(["tab" => "profile", "id" => "42"], $result->matchedRoute->getParams());
    }

    public function testMatcherHandlesMethodNotAllowed(): void
    {
        $router = new Router();
        $router->add(RouteEntry::create("GET", "/users", RouteAction::closure(fn () => [])));
        $router->add(RouteEntry::create("POST", "/users", RouteAction::closure(fn () => [])));

        $result = (new RouteMatcher($router))->match("DELETE", "/users");

        $this->assertFalse($result->isFound());
        $this->assertTrue($result->isMethodNotAllowed());
        $this->assertSame(["GET", "POST"], $result->allowedMethods);
    }

    public function testMatcherHandlesNotFound(): void
    {
        $router = new Router();
        $router->add(RouteEntry::create("GET", "/users", RouteAction::closure(fn () => [])));

        $result = (new RouteMatcher($router))->match("GET", "/missing");

        $this->assertFalse($result->isFound());
        $this->assertFalse($result->isMethodNotAllowed());
    }

    public function testRegistrationNormalizesMethodsAndPreservesRoutePrecedence(): void
    {
        $router = new Router();
        $first = RouteEntry::create("get", "/items", static fn() => []);
        $second = RouteEntry::create(["pOsT", "GET", "post"], "/items", static fn() => []);
        $router->add($first);
        $router->add($second);

        self::assertSame("GET", $first->getMethod());
        self::assertSame(["GET"], $first->getMethods());
        self::assertSame(["POST", "GET"], $second->getMethod());
        self::assertSame("POST|GET", $second->getMethodList());

        $matcher = new RouteMatcher($router);
        self::assertSame($first, $matcher->match("gEt", "/items")->matchedRoute?->getRouteEntry());
        self::assertSame($second, $matcher->match("post", "/items")->matchedRoute?->getRouteEntry());
        self::assertSame(["GET", "POST"], $matcher->match("delete", "/items")->allowedMethods);
    }

    public function testMatcherHandlesMultipleMethodsOnRoute(): void
    {
        $route = RouteEntry::create(["GET", "POST"], "/users", RouteAction::closure(fn () => []));
        $router = new Router();
        $router->add($route);

        $result = (new RouteMatcher($router))->match("POST", "/users");

        $this->assertTrue($result->isFound());
        $this->assertSame($route, $result->matchedRoute->getRouteEntry());
    }

    public function testWildcardConsumesAtLeastOneSegmentAndMatchesTheRemainingPath(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/files/{path*}/edit/{id}", static fn() => [])->name("edit"));
        $matcher = new RouteMatcher($router);

        $params = ["path" => "docs/100%20 done", "id" => "a/b"];
        $url = $router->url("edit", $params);
        self::assertSame($params, $matcher->match("GET", $url)->matchedRoute?->getRouteParams());
        self::assertFalse($matcher->match("GET", "/files/a/view/1")->isFound());
        self::assertFalse($matcher->match("GET", "/files/edit/1")->isFound());
        self::assertFalse($matcher->match("GET", "/files//edit/1")->isFound());
        self::assertFalse($matcher->match("POST", "/files/a/view/1")->isMethodNotAllowed());
        self::assertSame(["GET"], $matcher->match("POST", "/files/a/b/edit/1")->allowedMethods);
    }

    public function testMatcherFindsRouteWithWildcardParam(): void
    {
        $route = RouteEntry::create("GET", "/resources/{path*}", RouteAction::closure(fn () => []));
        $router = new Router();
        $router->add($route);

        $result = (new RouteMatcher($router))->match("GET", "/resources/css/app.css");

        $this->assertTrue($result->isFound());
        $this->assertSame(["path" => "css/app.css"], $result->matchedRoute->getRouteParams());
    }
}
