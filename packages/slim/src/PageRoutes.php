<?php

declare(strict_types=1);

namespace Atom\Slim;

use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageRouteCompiler;
use Closure;
use Slim\Interfaces\RouteCollectorProxyInterface;

final class PageRoutes
{
    /** @param Closure(class-string<RoutedPage>): RoutedPage $factory */
    public function __construct(private readonly PageResponder $responder, private readonly Closure $factory) {}

    public function discover(RouteCollectorProxyInterface $routes, string ...$directories): void
    {
        $discovery = new PageDiscovery();
        $descriptors = [];
        foreach ($directories as $directory) {
            array_push($descriptors, ...$discovery->discover($directory, RoutedPage::class));
        }

        $names = [];
        foreach ((new PageRouteCompiler())->compile($descriptors) as $plan) {
            $page = $plan->descriptor;
            if ($page->middlewares !== []) {
                throw new PageDiscoveryException("Use Slim route group middleware for {$page->path}.");
            }
            $name = $page->name ?? "atom.page." . sha1($page->path);
            if ($name === "" || isset($names[$name])) {
                throw new PageDiscoveryException("Invalid or duplicate Slim route name: {$name}");
            }
            $names[$name] = true;
            $methods = ["GET", "HEAD"];
            if (in_array("POST", $plan->actionMethods, true)) {
                $methods[] = "POST";
            }
            $pattern = $page->path;
            foreach ($plan->placeholders as $key => $type) {
                if ($type === "int") {
                    $pattern = str_replace("{{$key}}", "{{$key}:[0-9]+}", $pattern);
                }
            }
            $responder = $this->responder;
            $factory = $this->factory;
            $routes->map($methods, $pattern, fn($request, $response) =>
                $responder->routed($request, $response, $plan, $factory)
            )->setName($name);
        }
    }
}
