<?php

declare(strict_types=1);

namespace Atom\Slim;

use Atom\Page\ActionResult;
use Atom\Page\CompiledPageRoute;
use Atom\Page\InvalidPageParameterException;
use Closure;
use Slim\Routing\RouteContext;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

final readonly class PageResponder
{
    public function __construct(private AtomView $view) {}

    public function respond(ServerRequestInterface $request, ResponseInterface $response, ControllerPage $page): ResponseInterface
    {
        return $this->dispatch($request, $response, $page, new PageLifecycle($page));
    }

    /** @internal */
    public function routed(
        ServerRequestInterface $request,
        ResponseInterface $response,
        CompiledPageRoute $plan,
        Closure $factory,
    ): ResponseInterface {
        self::startSession();
        $route = RouteContext::fromRequest($request)->getRoute();
        $name = $route->getName();
        $class = $plan->pageClass();
        $page = $factory($class);
        try {
            $input = $plan->parameters($page, $route->getArguments(), $request->getQueryParams());
        } catch (InvalidPageParameterException $error) {
            return $response->withStatus($error->source === "route" ? 404 : 400);
        }
        $page->attachRoute($request, $input);
        $lifecycle = new PageLifecycle($page, $name, parameters: $input);
        $navigate = function (array $values, string $state) use (
            $page, $request, $response, $plan, $factory, $class, $name,
        ): ?ResponseInterface {
            if ($page->status !== 200) {
                return null;
            }
            $url = $page->url();
            $next = $factory($class);
            $parameters = $plan->parameters(
                $next,
                array_intersect_key($values, $plan->placeholders),
                array_diff_key($values, $plan->placeholders),
            );
            $destination = new PageLifecycle($next, $name, parameters: $parameters);
            if ($request->getHeaderLine("X-Requested-With") !== "Atom") {
                self::stateManager()->redirect($destination->key, $state);
                return $response->withStatus(303)->withHeader("Location", $url);
            }
            $get = $request->withMethod("GET")->withParsedBody(null);
            $next->attachRoute($get, $parameters);
            $result = $this->dispatch($get, $response, $next, $destination, $state);
            return $result->getStatusCode() === 200
                ? $result->withHeader("X-Atom-Uri", $url)->withHeader("Cache-Control", "no-store")
                : $result;
        };
        return $this->dispatch($request, $response, $page, $lifecycle, navigate: $navigate);
    }

    private static function stateManager(): PageStateManager
    {
        return new PageStateManager(new StateSession(
            static fn(string $key) => $_SESSION["atom"][$key] ?? null,
            static fn(string $key, mixed $value) => $_SESSION["atom"][$key] = $value,
        ));
    }

    private static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException("Unable to start the page session.");
        }
    }

    private function dispatch(
        ServerRequestInterface $request,
        ResponseInterface $response,
        ControllerPage $page,
        PageLifecycle $lifecycle,
        ?string $snapshot = null,
        ?Closure $navigate = null,
    ): ResponseInterface {
        $method = $request->getMethod();
        if (!in_array($method, PageRequest::METHODS, true)) {
            return $response->withStatus(405)->withHeader("Allow", "GET, HEAD, POST");
        }

        self::startSession();
        $token = $_SESSION["atom"]["csrf"] ??= bin2hex(random_bytes(32));
        $body = [];
        if ($method === "POST") {
            $body = (array) $request->getParsedBody();
            $submitted = $body["_csrf"] ?? null;
            if (!is_string($submitted) || !hash_equals($token, $submitted)) {
                if ($page instanceof Page) {
                    return $response->withStatus(403);
                }
                $page->status = 403;
                return $this->view->renderPage($response, $page, $token)->withStatus($page->status);
            }
        }

        try {
            return $lifecycle->respond(
                new PageRequest($method, $body["_action"] ?? null, $body),
                $snapshot,
                ResponseInterface::class,
                function (\Closure $finish) use ($page, $response, $token): ResponseInterface {
                    $page->restoreFlash($_SESSION["atom"]["flash"] ?? "");
                    unset($_SESSION["atom"]["flash"]);
                    return $this->view->renderPage($response, $page, $token, $finish)->withStatus($page->status);
                },
                self::stateManager(),
                static function () use ($page): void {
                    if ($page->status === 200) {
                        $page->status = 422;
                    }
                },
                static function (ActionResult $result) use ($request, $response): ResponseInterface {
                    $location = $result->destination($request->getRequestTarget());
                    $_SESSION["atom"]["flash"] = $result->message;
                    return $response->withStatus(303)->withHeader("Location", $location);
                },
                initialize: $page instanceof Page ? $page->init(...) : null,
                onUri: $navigate,
            );
        } catch (InvalidPageActionInputException) {
            return $response->withStatus(400);
        }
    }
}
