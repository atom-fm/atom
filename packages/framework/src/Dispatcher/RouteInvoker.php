<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Api\Responses\UnprocessableContent;
use Atom\Di\Attributes\Inject;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\Hydrator\Exception\HydrationException;
use Atom\Hydrator\HydrationContext;
use Atom\Hydrator\HydrationTarget;
use Atom\Hydrator\RequestHydrator;
use Atom\Router\MatchedRoute;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use RuntimeException;

final readonly class RouteInvoker
{
    public function __construct(private Injector $injector)
    {
    }

    public function invoke(MatchedRoute $route, InjectionContext $context): mixed
    {
        $action = $route->getRouteAction();
        if ($action->closure !== null) {
            $handler = new ReflectionFunction($action->closure);
            if ($handler->getNumberOfParameters() === 0) {
                return ($action->closure)();
            }

            $arguments = $this->bindArguments($handler, $this->input($route, $context), $context);

            return $this->injector->invoke($action->closure, $arguments, $context);
        }

        $controllerType = $action->controllerType;
        $methodName = $action->methodName;
        if ($controllerType === null || $methodName === null) {
            throw new RuntimeException("Controller action must define controller type and method name.");
        }

        $reflection = new ReflectionClass($controllerType);
        if (!$reflection->hasMethod($methodName)) {
            throw new RuntimeException("Controller {$reflection->getName()} does not have method {$methodName}.");
        }

        $input = $this->input($route, $context);
        $handler = $reflection->getMethod($methodName);
        $arguments = $this->bindArguments($handler, $input, $context);
        $constructor = $reflection->getConstructor();
        $dependencies = $constructor === null ? [] : $this->bindArguments($constructor, $input, $context);
        $controller = $this->injector->instantiate($controllerType, $dependencies, $context);

        return $this->injector->invoke([$controller, $handler->getName()], $arguments, $context);
    }

    private function input(MatchedRoute $route, InjectionContext $context): HydrationContext
    {
        $request = $context->get(Request::class);
        return $request instanceof Request
            ? HydrationContext::fromRequest($request, $route->getRouteParams())
            : new HydrationContext(query: $route->getQueryParams(), route: $route->getRouteParams());
    }

    /** @return array<string, mixed> */
    private function bindArguments(
        ReflectionFunctionAbstract $handler,
        HydrationContext $input,
        InjectionContext $context
    ): array {
        $arguments = [];
        $hydrator = null;
        foreach ($handler->getParameters() as $parameter) {
            if ($parameter->getAttributes(Inject::class) !== []) {
                continue;
            }

            $target = HydrationTarget::fromParameter($parameter);
            $source = $input->handlerSource($target);
            if ($source === null) {
                continue;
            }

            $hydrator ??= $this->injector->get(RequestHydrator::class, $context);
            try {
                $arguments[$target->name] = $hydrator->bindParameter(
                    $target,
                    $input,
                    $handler->getName(),
                    preserveQueryStrings: true,
                    strictJsonIntegers: $source === "body" && $input->request?->hasJsonContentType(),
                    fallbackSource: $source
                );
            } catch (HydrationException $exception) {
                throw match ($source) {
                    "body", "file" => new UnprocessableContent("Invalid or missing {$source} field: {$target->sourceName}"),
                    "route" => new InvalidRouteParameterException($exception->getMessage(), previous: $exception),
                    default => new InvalidQueryParameterException($exception->getMessage(), previous: $exception),
                };
            }
        }

        return $arguments;
    }
}
