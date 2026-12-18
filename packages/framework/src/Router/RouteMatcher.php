<?php

declare(strict_types=1);

namespace Atom\Router;

final class RouteMatcher
{
    public function __construct(private Router $router)
    {
    }

    /**
     * @param array<string, mixed> $queryParams
     */
    public function match(string $method, string $path, array $queryParams = []): RouteMatchResult
    {
        $method = strtoupper($method);
        $requestSegments = self::requestSegments($path);
        $allowedMethods = [];

        foreach ($this->router->routes() as $route) {
            $routeParams = self::matchSegments($route->getFullPath(), $requestSegments);

            if ($routeParams === null) {
                continue;
            }

            $routeMethods = $route->getMethods();
            if (in_array($method, $routeMethods, true)) {
                return RouteMatchResult::found(new MatchedRoute($route, $routeParams, $queryParams));
            }

            array_push($allowedMethods, ...$routeMethods);
        }

        return $allowedMethods === []
            ? RouteMatchResult::notFound()
            : RouteMatchResult::methodNotAllowed($allowedMethods);
    }

    /**
     * @internal
     * @return array<string, string>|null
     */
    public static function matchPath(string $routePath, string $path): ?array
    {
        return self::matchSegments($routePath, self::requestSegments($path));
    }

    /** @return list<string> */
    private static function requestSegments(string $path): array
    {
        // Split before decoding so an encoded slash stays inside its segment.
        return array_map(rawurldecode(...), self::splitPath($path));
    }

    /**
     * @param list<string> $requestSegments
     * @return array<string, string>|null
     */
    private static function matchSegments(string $routePath, array $requestSegments): ?array
    {
        $routeSegments = self::splitPath($routePath);
        $extra = count($requestSegments) - count($routeSegments);
        if ($extra < 0) {
            return null;
        }

        $params = [];
        $index = 0;
        foreach ($routeSegments as $segment) {
            $parameter = Router::parseParameter($segment);
            if ($parameter === null) {
                if ($segment !== $requestSegments[$index++]) {
                    return null;
                }
            } elseif ($parameter["wildcard"]) {
                // Reserve one segment for each remaining part of the route.
                $length = 1 + $extra;
                $parts = array_slice($requestSegments, $index, $length);
                if (in_array("", $parts, true)) {
                    return null;
                }
                $params[$parameter["name"]] = implode("/", $parts);
                $index += $length;
                $extra = 0;
            } else {
                $params[$parameter["name"]] = $requestSegments[$index++];
            }
        }

        return $extra === 0 ? $params : null;
    }

    /**
     * @internal
     * @return list<string>
     */
    public static function splitPath(string $path): array
    {
        $path = trim($path, " /");

        return $path === "" ? [] : explode("/", $path);
    }
}
