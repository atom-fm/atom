<?php

declare(strict_types=1);

namespace Atom\Router;

/** @internal */
final class RouteConflictChecker
{
    /** @return list<array{string, string, string, ?string, string}> */
    public static function check(Router $router): array
    {
        $names = [];
        $patterns = [];
        $dynamic = [];
        $issues = [];

        foreach ($router->routes() as $route) {
            $path = $route->getFullPath();
            $name = $route->getName();
            if ($name !== null) {
                $names[$name] ??= $path;
                if ($names[$name] !== $path) {
                    $issues[] = ["Conflicting name", $route->getMethodList(), $path, $name, $names[$name]];
                }
            }

            $pattern = new RoutePattern($path);
            foreach ($route->getMethods() as $method) {
                $previous = $patterns[$method][$pattern->signature] ?? null;
                if ($previous !== null) {
                    $issues[] = ["Duplicate", $method, $path, $name, $previous];
                    continue;
                }
                $patterns[$method][$pattern->signature] = $path;

                foreach ($dynamic[$method] ?? [] as $earlier) {
                    if ($earlier->covers($pattern)) {
                        $issues[] = ["Shadowed", $method, $path, $name, $earlier->path];
                        continue 2;
                    }
                }
                if ($pattern->dynamic) {
                    $dynamic[$method][] = $pattern;
                }
            }
        }

        return $issues;
    }
}
