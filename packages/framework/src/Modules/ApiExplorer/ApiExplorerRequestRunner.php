<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Api\ApiModelBuilder;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Dispatcher\Dispatcher;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Router\MatchedRoute;
use Atom\Router\RouteEntry;
use Throwable;

final readonly class ApiExplorerRequestRunner
{
    public function __construct(
        private Injector $injector,
        private ApiModelBuilder $builder,
        private MatchedRoute $route
    )
    {
    }

    public function preview(string $method, string $url, string $body): string
    {
        $options = ApiExplorerOptions::fromRoute($this->route);
        $parts = trim($url) === "" ? false : parse_url($url);
        if ($parts === false) {
            return $this->formatResponse(
                (new Response())->status(HttpStatus::BadRequest)->content("Invalid request URL.")
            );
        }
        try {
            $request = $this->requestFromForm($method, $parts, $body);
            $dispatcher = $this->injector->get(Dispatcher::class, new InjectionContext());
            $response = $dispatcher->handle(
                $request,
                fn(RouteEntry $route): bool => $this->builder->includes($route, $options->apiPathPrefix)
            );
            return $this->formatResponse($response);
        } catch (Throwable) {
            return $this->formatResponse(
                (new Response())->status(HttpStatus::InternalServerError)->content("The request could not be completed.")
            );
        }
    }

    /** @param array{path?: string, query?: string} $parts */
    private function requestFromForm(string $method, array $parts, string $rawBody): Request
    {
        $path = $parts["path"] ?? "/";
        $query = [];

        if (isset($parts["query"])) {
            parse_str($parts["query"], $query);
        }

        if ($path === "" || $path[0] !== "/") {
            $path = "/" . $path;
        }

        return new Request(
            $method,
            $path,
            $query,
            [],
            $rawBody,
            [],
            [],
            ["Content-Type" => "application/json", "Accept" => "application/json"]
        );
    }

    private function formatResponse(Response $response): string
    {
        $content = $response->getContent();
        if (!preg_match("//u", $content)) {
            $content = "Binary response (" . strlen($content) . " bytes)";
        }
        $decoded = json_decode($content);

        if (json_last_error() === JSON_ERROR_NONE) {
            $content = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $content;
        }

        return "HTTP {$response->getStatus()} {$response->getReasonPhrase()}\n\n" . $content;
    }
}
