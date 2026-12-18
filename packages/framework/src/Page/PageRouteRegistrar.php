<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\MiddlewareInterface;
use Atom\Router\RouteAction;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use Atom\Support\Paths;

final readonly class PageRouteRegistrar
{
    public function __construct(
        private PageDiscovery $discovery = new PageDiscovery(),
        private PageActionDiscovery $actions = new PageActionDiscovery()
    ) {
    }

    /** @param list<PageDirectory> $directories */
    public function registerDirectories(Router $router, array $directories, Paths $paths, bool $useCache = false): void
    {
        $cache = $useCache ? PageRouteCache::load($paths) : [];
        foreach ($directories as $directory) {
            [$descriptors, $methods] = $cache[$directory->directory]
                ?? [$this->discovery->discover($paths->resolve($directory->directory)), []];

            $this->register($router, $descriptors, $directory->pathPrefix, $directory->middlewares, $methods);
        }
    }

    /**
     * @param array<class-string<MiddlewareInterface>|MiddlewareInterface> $middlewares
     * @return RouteEntry[]
     */
    public function registerDirectory(
        Router $router,
        string $directory,
        string $pathPrefix = "",
        array $middlewares = []
    ): array {
        return $this->register($router, $this->discovery->discover($directory), $pathPrefix, $middlewares);
    }

    /**
     * @param PageDescriptor[] $descriptors
     * @param array<class-string<MiddlewareInterface>|MiddlewareInterface> $middlewares
     * @param array<class-string<Page>, string[]> $actionMethods
     * @return RouteEntry[]
     */
    public function register(
        Router $router,
        array $descriptors,
        string $pathPrefix = "",
        array $middlewares = [],
        array $actionMethods = []
    ): array {
        $entries = [];
        $scores = array_map(fn(PageDescriptor $page): int => $this->pathScore($page->path), $descriptors);
        arsort($scores, SORT_NUMERIC);

        foreach ($scores as $index => $_) {
            $descriptor = $descriptors[$index];
            $path = Router::joinPaths($pathPrefix, $descriptor->path);
            $metadata = new PageRouteMetadata($descriptor->pageClass);
            $routeMiddlewares = [...$middlewares, ...$descriptor->middlewares];
            $render = RouteEntry::create("GET", $path, RouteAction::method(PageRouteHandler::class, "render"));
            if ($descriptor->name !== null) {
                $render->name($descriptor->name);
            }

            $routes = [$render];
            $methods = $actionMethods[$descriptor->pageClass] ??= $this->actions->methods($descriptor->pageClass);
            foreach ($methods as $method) {
                $routes[] = RouteEntry::create($method, $path, RouteAction::method(PageActionHandler::class, "handle"));
            }

            foreach ($routes as $entry) {
                $entry->metadata($metadata);
                $this->applyPresentation($entry, $descriptor);
                foreach ($routeMiddlewares as $middleware) {
                    $entry->middleware($middleware);
                }

                $router->add($entry);
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function pathScore(string $path): int
    {
        $score = 0;

        foreach (explode("/", trim($path, " /")) as $segment) {
            if ($segment === "") {
                continue;
            }

            $score += str_starts_with($segment, "{") && str_ends_with($segment, "}") ? 1 : 10;
        }

        return $score;
    }

    private function applyPresentation(RouteEntry $entry, PageDescriptor $descriptor): void
    {
        if ($descriptor->title !== null) {
            $entry->title($descriptor->title);
        }

        if ($descriptor->description !== null) {
            $entry->description($descriptor->description);
        }
    }
}
