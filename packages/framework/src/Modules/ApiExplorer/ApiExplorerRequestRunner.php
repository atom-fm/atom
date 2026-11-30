<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Dispatcher\Dispatcher;
use Atom\Http\Request;
use Atom\Http\Response;
use Throwable;

final readonly class ApiExplorerRequestRunner
{
    public function __construct(private Injector $injector)
    {
    }

    public function preview(string $method, string $url, string $body): string
    {
        $request = $this->requestFromForm($method, $url, $body);
        try {
            $dispatcher = $this->injector->get(Dispatcher::class, new InjectionContext());
            return $this->formatResponse($dispatcher->handle($request));
        } catch (Throwable $exception) {
            return "HTTP 500 Internal Server Error\n\n" . $exception::class . ": " . $exception->getMessage();
        }
    }

    private function requestFromForm(string $method, string $url, string $rawBody): Request
    {
        $parts = parse_url($url);
        $path = (string) ($parts["path"] ?? "/");
        $query = [];

        if (isset($parts["query"])) {
            parse_str((string) $parts["query"], $query);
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
        $decoded = json_decode($content, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            $content = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: $content;
        }

        return "HTTP {$response->getStatus()} {$response->getReasonPhrase()}\n\n" . $content;
    }
}
