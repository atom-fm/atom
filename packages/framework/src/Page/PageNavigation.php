<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\InjectionContext;
use Atom\Http\Request;
use Atom\Router\MatchedRoute;
use Atom\Router\RouteMatcher;

/** Internal GET navigation after a Page action. */
final readonly class PageNavigation
{
    private function __construct(
        public Request $request,
        public MatchedRoute $route
    ) {}

    public static function resolve(string $url, MatchedRoute $route, Request $request): self
    {
        $uri = parse_url($url);
        $path = $uri["path"] ?? "";
        $entry = $route->getRouteEntry();
        $parameters = RouteMatcher::matchPath($entry->getFullPath(), $path)
            ?? throw new PageActionException("Updated URI does not match the Page route.");

        $queryString = $uri["query"] ?? "";
        parse_str($queryString, $query);

        return new self(
            new Request(
                "GET",
                $path,
                $query,
                serverParams: [
                    "REQUEST_METHOD" => "GET",
                    "REQUEST_URI" => ($path === "" ? "/" : $path) . ($queryString === "" ? "" : "?" . $queryString),
                    "QUERY_STRING" => $queryString,
                ] + $request->server()->toArray(),
                headers: $request->headers()->toArray()
            ),
            new MatchedRoute($entry, $parameters, $query)
        );
    }

    public function createContext(InjectionContext $parent): InjectionContext
    {
        $context = clone $parent;
        $context->set(Request::class, $this->request);
        $context->set(MatchedRoute::class, $this->route);

        return $context;
    }
}
