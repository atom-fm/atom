<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages;

use Atom\Http\MiddlewareInterface;
use Atom\Http\MiddlewareRegistry;
use Atom\Http\Request;
use Atom\Modules\DiagnosticSanitizer;
use Atom\Router\MatchedRoute;

/** @internal */
final class RequestDiagnostics
{
    /** @return array<string, mixed> */
    public function describe(Request $request, ?MatchedRoute $match, ?MiddlewareRegistry $global): array
    {
        $entry = $match?->getRouteEntry();
        $details = ["route" => $entry?->getFullPath()];
        if ($entry !== null) {
            $details["name"] = $entry->getName();
            $details["controller"] = $entry->getController() === null
                ? "Closure"
                : $entry->getController() . "::" . $entry->getMethodName();
        }

        $name = static fn(string|MiddlewareInterface $item): string => is_string($item) ? $item : $item::class;
        $details["middleware"] = [
            "global" => array_map($name, $global?->all() ?? []),
            "route" => array_map($name, $match?->getMiddlewares() ?? []),
        ];
        $sanitizer = new DiagnosticSanitizer();
        $details["parameters"] = [
            "route" => $sanitizer->sanitize($match?->getRouteParams() ?? []),
            "query" => $sanitizer->sanitize($request->getQueryParams()),
            "body" => $sanitizer->sanitize($request->getParsedBody()),
        ];
        return $details;
    }
}
