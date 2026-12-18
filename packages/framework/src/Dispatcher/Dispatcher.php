<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Api\ApiErrorResponse;
use Atom\Api\Responses\UnprocessableContent;
use Atom\Router\Router;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Router\MatchedRoute;
use Atom\Router\RouteEntry;
use Atom\Router\RouteMatcher;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Http\RequestHandlerInterface;
use Atom\Module\ModuleScope;
use Atom\Page\InvalidPageActionInputException;
use Atom\View\Component\ComponentRegistry;

final class Dispatcher implements RequestHandlerInterface
{
    public function __construct(
        private Router $router,
        private Injector $injector,
        private RouteInvoker $routeInvoker,
        private ResultConverter $resultConverter,
        private InjectionContext $context,
        private ?ErrorPageHandlerInterface $errors = null
    ) {
    }

    private function errors(): ErrorPageHandlerInterface
    {
        return $this->errors ??= $this->injector->get(ErrorPageHandlerInterface::class, $this->context);
    }

    private function getUriPath(Request $request): string
    {
        $path = explode("?", $request->getPath(), 2)[0];
        $script = str_replace("\\", "/", $request->server()->string("SCRIPT_NAME"));
        $base = rtrim(dirname($script), "/");

        if ($base !== "" && $base !== ".") {
            if ($path === $base) {
                return "/";
            }
            if (str_starts_with($path, $base . "/")) {
                return substr($path, strlen($base));
            }

            // SCRIPT_NAME can be decoded. Compare only the base segments and leave the route encoded.
            if (str_contains($path, "%")) {
                $directory = explode("/", $base);
                $parts = explode("/", $path, count($directory) + 1);
                $prefix = array_splice($parts, 0, count($directory));
                if (array_map(rawurldecode(...), $prefix) === $directory) {
                    return "/" . ($parts[0] ?? "");
                }
            }
        }

        return $path;
    }

    /** @param (callable(RouteEntry): bool)|null $allowRoute */
    public function handle(Request $request, ?callable $allowRoute = null): Response
    {
        $request = $this->effectiveRequest($request);
        $method = $request->getMethod();
        $uriPath = $this->getUriPath($request);

        $match = (new RouteMatcher($this->router))->match($method, $uriPath, $request->query()->toArray());

        if ($match->isMethodNotAllowed()) {
            return $this->errors()->forStatus(HttpStatus::MethodNotAllowed->value, $request, [
                "Allow" => implode(", ", $match->allowedMethods),
            ]);
        }

        if (!$match->isFound() || ($allowRoute !== null && !$allowRoute($match->matchedRoute->getRouteEntry()))) {
            return $this->errors()->forStatus(HttpStatus::NotFound->value, $request);
        }

        if ($request->hasInvalidJsonBody()) {
            return $this->errors()->forStatus(HttpStatus::BadRequest->value, $request);
        }

        $matchedRoute = $match->matchedRoute;
        $context = $this->context;
        $context->set(MatchedRoute::class, $matchedRoute);
        $scope = $matchedRoute->getRouteEntry()->getMetadataOfType(ModuleScope::class);
        if ($scope instanceof ModuleScope) {
            $context->set(ModuleScope::class, $scope);
            $context->set(ComponentRegistry::class, $scope->components);
        }

        $handler = new MatchedRouteHandler($matchedRoute, $this->routeInvoker, $this->resultConverter, $context);
        $definitions = $matchedRoute->getMiddlewares();
        if ($definitions !== []) {
            // Middleware constructors need the effective request before the handler receives any changes.
            $context->set(Request::class, $request);
            $middlewares = MiddlewarePipeline::resolve($definitions, $this->injector, $context);
            $handler = MiddlewarePipeline::wrap($handler, $middlewares);
        }

        try {
            return $handler->handle($request);
        } catch (ApiErrorResponse $error) {
            return $this->resultConverter->toResponse($error, $context);
        } catch (InvalidDtoBodyException $error) {
            return $this->resultConverter->toResponse(new UnprocessableContent($error->getMessage()), $context);
        } catch (InvalidRouteParameterException|InvalidQueryParameterException|InvalidPageActionInputException) {
            return $this->errors()->forStatus(HttpStatus::BadRequest->value, $request);
        }
    }

    private function effectiveRequest(Request $request): Request
    {
        if ($request->getMethod() !== "POST") {
            return $request;
        }

        if (strcasecmp($request->headers()->get("X-Atom-Intent", "") ?? "", "navigate") !== 0) {
            return $request;
        }

        if (strcasecmp($request->headers()->get("X-Atom-Method", "") ?? "", "GET") !== 0) {
            return $request;
        }

        return $request->withMethod("GET");
    }
}
