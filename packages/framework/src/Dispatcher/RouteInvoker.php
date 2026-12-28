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
use Atom\Router\RouteAction;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use RuntimeException;
use WeakMap;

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

            $arguments = $this->bindArguments(
                $this->targets($handler), $handler->getName(), $this->input($route, $context), $context
            );

            return $this->injector->invoke($action->closure, $arguments, $context);
        }

        $controllerType = $action->controllerType;
        $methodName = $action->methodName;
        if ($controllerType === null || $methodName === null) {
            throw new RuntimeException("Controller action must define controller type and method name.");
        }

        // Route actions live across requests. Cache metadata only, never request values or services.
        /** @var WeakMap<RouteAction, array{string, list<HydrationTarget>, list<HydrationTarget>}> $plans */
        static $plans = new WeakMap();
        [$method, $parameters, $constructor] = $plans[$action] ??= $this->plan($controllerType, $methodName);

        $arguments = $dependencies = [];
        if ($parameters !== [] || $constructor !== []) {
            $input = $this->input($route, $context);
            $arguments = $this->bindArguments($parameters, $method, $input, $context);
            $dependencies = $this->bindArguments($constructor, "__construct", $input, $context);
        }
        $controller = $this->injector->instantiate($controllerType, $dependencies, $context);

        return $this->injector->invoke([$controller, $method], $arguments, $context);
    }

    /** @return array{string, list<HydrationTarget>, list<HydrationTarget>} */
    private function plan(string $controllerType, string $methodName): array
    {
        $reflection = new ReflectionClass($controllerType);
        if (!$reflection->hasMethod($methodName)) {
            throw new RuntimeException("Controller {$reflection->getName()} does not have method {$methodName}.");
        }

        $handler = $reflection->getMethod($methodName);
        $constructor = $reflection->getConstructor();
        return [$handler->getName(), $this->targets($handler), $constructor ? $this->targets($constructor) : []];
    }

    /** @return list<HydrationTarget> */
    private function targets(ReflectionFunctionAbstract $handler): array
    {
        $targets = [];
        foreach ($handler->getParameters() as $parameter) {
            if ($parameter->getAttributes(Inject::class) === []) {
                $targets[] = HydrationTarget::fromParameter($parameter);
            }
        }
        return $targets;
    }

    private function input(MatchedRoute $route, InjectionContext $context): HydrationContext
    {
        $request = $context->get(Request::class);
        return $request instanceof Request
            ? HydrationContext::fromRequest($request, $route->getRouteParams())
            : new HydrationContext(query: $route->getQueryParams(), route: $route->getRouteParams());
    }

    /**
     * @param list<HydrationTarget> $targets
     * @return array<string, mixed>
     */
    private function bindArguments(
        array $targets,
        string $handlerName,
        HydrationContext $input,
        InjectionContext $context
    ): array {
        $arguments = [];
        $hydrator = null;
        foreach ($targets as $target) {
            $source = $input->handlerSource($target);
            if ($source === null) {
                continue;
            }

            $hydrator ??= $this->injector->get(RequestHydrator::class, $context);
            try {
                $arguments[$target->name] = $hydrator->bindParameter(
                    $target,
                    $input,
                    $handlerName,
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
