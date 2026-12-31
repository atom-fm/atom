<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageParameter;
use Atom\Page\PageRouteCompiler;
use Illuminate\Support\Facades\Route;

final class PageRoutes
{
    public static function discover(string ...$directories): void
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
                throw new PageDiscoveryException("Use Laravel route group middleware for {$page->path}.");
            }
            $name = $page->name ?? "atom.page." . sha1($page->path);
            if ($name === "" || isset($names[$name])) {
                throw new PageDiscoveryException("Invalid or duplicate Laravel route name: {$name}");
            }
            $names[$name] = true;
            $methods = ["GET", "HEAD"];
            if (in_array("POST", $plan->actionMethods, true)) {
                $methods[] = "POST";
            }
            $route = Route::match($methods, $page->path, PageController::class)->name($name);
            foreach ($plan->placeholders as $key => $type) {
                if ($type === "int") {
                    $route->whereNumber($key);
                }
            }

            // Laravel exports actions as PHP arrays when building its route cache.
            $route->setAction($route->getAction() + ["atomPage" => [
                "descriptor" => get_object_vars($page),
                "placeholders" => $plan->placeholders,
                "actionMethods" => $plan->actionMethods,
                "bindings" => array_map(static fn(PageParameter $field) => get_object_vars($field), $plan->bindings),
            ]]);
        }
    }
}
