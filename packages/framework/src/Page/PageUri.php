<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\Request;
use Atom\Router\MatchedRoute;
use Atom\Router\Router;

final readonly class PageUri
{
    public function hasBindings(Page $page): bool
    {
        return (new UriBindings())->hasBindings($page);
    }

    /** @param array<string, mixed> $overrides */
    public function url(Page $page, MatchedRoute $route, array $overrides = []): string
    {
        ["values" => $values, "defaults" => $defaults] = (new UriBindings())->collect(
            $page,
            $route->getRouteParams(),
            $overrides
        );
        $segments = explode("/", $route->getRouteEntry()->getFullPath());
        foreach ($segments as $index => $segment) {
            $parameter = Router::parseParameter($segment);
            if ($parameter === null) {
                continue;
            }

            $name = $parameter["name"];
            $value = $values[$name] ?? null;
            if (!is_scalar($value) || (string) $value === "") {
                throw new PageActionException("Missing URI route parameter '{$name}'.");
            }
            $segments[$index] = Router::encodeParameter((string) $value, $parameter["wildcard"])
                ?? throw new PageActionException("URI route parameters cannot contain empty or dot segments.");
            unset($values[$name]);
        }

        foreach ($values as $name => $value) {
            if ($value === "" || $value === ($defaults[$name] ?? null) || $value === null) {
                unset($values[$name]);
            }
        }

        return Request::buildUri(implode("/", $segments), $values);
    }
}
