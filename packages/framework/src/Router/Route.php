<?php

declare(strict_types=1);

namespace Atom\Router;

use Closure;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;
use Atom\Router\Attributes\ApiController;
use Atom\Router\Attributes\Controller;
use Atom\Router\Attributes\HttpRoute;

final class Route
{
    private static ?Router $router = null;
    /** @var list<array{router: Router, controller: ?string}> */
    private static array $scopes = [];

    public static function setRouter(Router $router): void
    {
        self::$router = $router;
        self::$scopes = [];
    }

    public static function clearRouter(?Router $owner = null): void
    {
        if ($owner !== null && self::$router !== $owner) {
            return;
        }
        self::$router = null;
        self::$scopes = [];
    }

    public static function getRouter(): Router
    {
        if (self::$router === null) {
            throw new RuntimeException("No shared router has been configured.");
        }

        return self::$router;
    }

    /**
     * @param array<string, string|int> $parameters
     * @param array<string, mixed> $query
     */
    public static function url(string $name, array $parameters = [], array $query = []): string
    {
        return self::getRouter()->url($name, $parameters, $query);
    }

    private static function currentRouter(): Router
    {
        $index = array_key_last(self::$scopes);
        return $index === null ? self::getRouter() : self::$scopes[$index]["router"];
    }

    private static function currentController(): ?string
    {
        $index = array_key_last(self::$scopes);
        return $index === null ? null : self::$scopes[$index]["controller"];
    }

    public static function addRoute(string|array $method, string $path, mixed $handler = null): RouteEntry
    {
        $router = self::currentRouter();
        if ($handler === null || is_string($handler)) {
            $controller = self::currentController()
                ?? throw new RuntimeException("No route controller has been configured for controller action shorthand.");
            $handler = [$controller, $handler === null || $handler === "" ? $path : $handler];
        }

        $entry = RouteEntry::create($method, $path, $handler);
        $router->add($entry);
        return $entry;
    }

    public static function getOrPost(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute(["GET", "POST"], $path, $handler);
    }

    public static function get(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("GET", $path, $handler);
    }

    public static function post(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("POST", $path, $handler);
    }

    public static function put(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("PUT", $path, $handler);
    }

    public static function patch(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("PATCH", $path, $handler);
    }

    public static function delete(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("DELETE", $path, $handler);
    }

    public static function head(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("HEAD", $path, $handler);
    }

    public static function options(string $path, mixed $handler = null): RouteEntry
    {
        return self::addRoute("OPTIONS", $path, $handler);
    }

    public static function group(string $path = "", ?Closure $routeBuilder = null): Router
    {
        $group = new Router($path);
        self::currentRouter()->add($group);
        return self::buildRoutes($group, self::currentController(), $routeBuilder);
    }

    public static function controller(string $controller, ?Closure $routeBuilder = null): Router
    {
        return self::buildRoutes(self::currentRouter(), $controller, $routeBuilder);
    }

    private static function buildRoutes(Router $router, ?string $controller, ?Closure $routeBuilder): Router
    {
        if ($routeBuilder === null) {
            return $router;
        }

        self::$scopes[] = ["router" => $router, "controller" => $controller];
        try {
            $routeBuilder($router);
        } finally {
            array_pop(self::$scopes);
        }

        return $router;
    }

    public static function attach(string $controller): Router
    {
        $router = self::currentRouter();
        self::attachController($router, $controller);
        return $router;
    }

    public static function attachTo(string $path, string $controller): Router
    {
        $router = self::group($path);
        self::attachController($router, $controller);

        return $router;
    }

    private static function attachController(Router $router, string $controller): void
    {
        $class = new ReflectionClass($controller);
        $attributes = $class->getAttributes(Controller::class, \ReflectionAttribute::IS_INSTANCEOF);
        if (count($attributes) > 1) {
            throw new RuntimeException("{$controller} must declare only one controller attribute.");
        }
        $options = $attributes === [] ? new Controller() : $attributes[0]->newInstance();

        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ($method->getAttributes(HttpRoute::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $route = $attribute->newInstance();
                $entry = RouteEntry::create(
                    $route->method,
                    Router::joinPaths($options->path, $route->path),
                    [$controller, $method->getName()]
                );
                if ($options instanceof ApiController) {
                    $entry->api();
                }
                foreach ([...$options->middlewares, ...$route->middlewares] as $middleware) {
                    $entry->middleware($middleware);
                }
                if ($route->name !== null) {
                    $entry->name($route->name);
                }
                if ($route->title !== null) {
                    $entry->title($route->title);
                }
                if ($route->description !== null) {
                    $entry->description($route->description);
                }
                $router->add($entry);
            }
        }
    }
}
