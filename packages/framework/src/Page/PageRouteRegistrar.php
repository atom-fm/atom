<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\MiddlewareInterface;
use Atom\Router\RouteAction;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use Atom\Support\Paths;

final class PageRouteRegistrar
{
    public function __construct(
        private ?PageDiscovery $discovery = null,
        private ?PageActionDiscovery $actions = null
    ) {
    }

    /** @param list<PageDirectory> $directories */
    public function registerDirectories(Router $router, array $directories, Paths $paths, bool $useCache = false): void
    {
        $cache = $useCache ? PageRouteCache::load($paths) : [];
        foreach ($directories as $directory) {
            [$descriptors, $methods] = $cache[$directory->directory]
                ?? [($this->discovery ??= new PageDiscovery())->discover($paths->resolve($directory->directory), Page::class), []];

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
        return $this->register($router, ($this->discovery ??= new PageDiscovery())->discover($directory, Page::class), $pathPrefix, $middlewares);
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
        foreach (PageRouteCompiler::ordered($descriptors) as $descriptor) {
            $path = Router::joinPaths($pathPrefix, $descriptor->path);
            $metadata = new PageRouteMetadata($descriptor->pageClass);
            $routeMiddlewares = [...$middlewares, ...$descriptor->middlewares];
            $render = RouteEntry::create("GET", $path, RouteAction::method(PageRouteHandler::class, "render"));
            if ($descriptor->name !== null) {
                $render->name($descriptor->name);
            }

            $routes = [$render];
            $methods = [];
            if ($descriptor->actions) {
                $methods = $actionMethods[$descriptor->pageClass] ??=
                    ($this->actions ??= new PageActionDiscovery())->methods($descriptor->pageClass);
            }
            foreach ($methods as $method) {
                $routes[] = RouteEntry::create($method, $path, RouteAction::method(PageActionHandler::class, "dispatch"));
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
