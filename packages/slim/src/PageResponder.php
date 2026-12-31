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
        $class = $plan->descriptor->pageClass;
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
                self::persist($destination->key, $state);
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

    private static function persist(string $key, ?string $state): void
    {
        if ($state === null || $state === "") {
            unset($_SESSION["atom"]["state"][$key]);
        } else {
            $_SESSION["atom"]["state"][$key] = $state;
        }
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
        $key = $lifecycle->key;
        $state = $snapshot ?? $_SESSION["atom"]["state"][$key] ?? null;
        $token = $_SESSION["atom"]["csrf"] ??= bin2hex(random_bytes(32));
        $body = [];
        if ($method === "POST") {
            $body = (array) $request->getParsedBody();
            $submitted = $body["_csrf"] ?? null;
            if (!is_string($submitted) || !hash_equals($token, $submitted)) {
                if ($page instanceof Page) {
                    return $response->withStatus(403);
                }
                $lifecycle->restore($state);
                $page->status = 403;
                return $this->view->renderPage($response, $page, $token)->withStatus($page->status);
            }
        }

        try {
            return $lifecycle->run(
                new PageRequest($method, $body["_action"] ?? null, $body),
                $state,
                ResponseInterface::class,
                function () use ($page, $response, $token): ResponseInterface {
                    $page->restoreFlash($_SESSION["atom"]["flash"] ?? "");
                    unset($_SESSION["atom"]["flash"]);
                    return $this->view->renderPage($response, $page, $token)->withStatus($page->status);
                },
                static fn(?string $state) => self::persist($key, $state),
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
