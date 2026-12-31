<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageRouteCompiler;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yiisoft\Router\Route;

final class PageRoutes
{
    /** @return list<Route> */
    public static function discover(string ...$directories): array
    {
        $discovery = new PageDiscovery();
        $descriptors = [];
        foreach ($directories as $directory) {
            array_push($descriptors, ...$discovery->discover($directory, RoutedPage::class));
        }

        $routes = [];
        foreach ((new PageRouteCompiler())->compile($descriptors) as $plan) {
            $route = $plan->descriptor;
            if ($route->middlewares !== []) {
                throw new PageDiscoveryException("Use Yii middleware on the route group for {$route->path}.");
            }
            $name = $route->name ?? "atom.page." . sha1($route->path);
            if ($name === "" || isset($routes[$name])) {
                throw new PageDiscoveryException("Invalid or duplicate Yii route name: {$name}");
            }
            $pattern = "/" . trim($route->path, "/");
            foreach ($plan->placeholders as $key => $type) {
                if ($type === "int") {
                    $pattern = str_replace("{{$key}}", "{{$key}:[0-9]+}", $pattern);
                }
            }
            $methods = in_array("POST", $plan->actionMethods, true) ? ["GET", "POST"] : ["GET"];
            $routes[$name] = Route::methods($methods, $pattern)->name($name)->action(
                static fn(ServerRequestInterface $request, PageEndpoint $endpoint): ResponseInterface =>
                    $endpoint->handle($request, $plan),
            );
        }
        return array_values($routes);
    }
}
