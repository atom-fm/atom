<?php

declare(strict_types=1);

namespace Atom\Api;

use Atom\Api\Attributes\ArrayOf;
use Atom\Api\Attributes\ErrorResponse;
use Atom\Api\Attributes\ResponseOf;
use Atom\Api\Responses\Created;
use Atom\Collections\PagePayload;
use Atom\Collections\PagedCollection;
use Atom\Di\Attributes\Inject;
use Atom\Http\HttpStatus;
use Atom\Orm\PageResult;
use Atom\Hydrator\HydrationPlanFactory;
use Atom\Hydrator\HydrationTarget;
use Atom\Router\RouteAction;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use Atom\Validation\Rules\Required;
use Atom\Validation\ValidationRuleInterface;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use RuntimeException;

final class ApiModelBuilder
{
    private const MAX_SCHEMA_DEPTH = 3;

    /** @var array<string, list<ApiFieldDescriptor>> */
    private array $dtoFields = [];

    public function __construct(private readonly HydrationPlanFactory $plans = new HydrationPlanFactory())
    {
    }

    public function describe(Router $router, ?string $pathPrefix = null): ApiDescription
    {
        $endpoints = [];
        foreach ($router->routes() as $route) {
            if ($this->includes($route, $pathPrefix)) {
                $endpoints[] = $this->describeRoute($route);
            }
        }
        return new ApiDescription($endpoints);
    }

    public function includes(RouteEntry $route, ?string $pathPrefix = null): bool
    {
        if (!$route->isApi() || $route->getMetadataOfType(ApiHidden::class) !== null) {
            return false;
        }

        if ($pathPrefix === null || trim($pathPrefix) === "") {
            return true;
        }

        $prefix = "/" . trim($pathPrefix, " /");
        $path = "/" . trim($route->getFullPath(), " /");

        return $prefix === "/" || $path === $prefix || str_starts_with($path, $prefix . "/");
    }

    private function describeRoute(RouteEntry $route): ApiEndpointDescriptor
    {
        $handler = $this->reflectHandler($route->getRouteAction());
        $reflectionType = $handler->getReturnType();
        $returnType = $this->typeName($reflectionType);
        $responseOf = $this->responseType($handler);
        $errors = $this->errorResponses($handler);
        $successTypes = [];
        $hasTypedError = false;
        if ($reflectionType instanceof ReflectionUnionType) {
            $documentedStatuses = array_column($errors, "status");
            foreach ($reflectionType->getTypes() as $type) {
                if (!$type instanceof ReflectionNamedType || !class_exists($type->getName())) {
                    continue;
                }

                $class = $type->getName();
                $isApiResult = is_subclass_of($class, ApiResponse::class) || is_subclass_of($class, ApiErrorResponse::class);
                if (!$isApiResult || $class::STATUS->value < HttpStatus::BadRequest->value) {
                    $successTypes[] = $class;
                    continue;
                }

                $hasTypedError = true;
                $status = $class::STATUS->value;
                if (!in_array($status, $documentedStatuses, true)) {
                    $errors[] = new ApiErrorResponseDescriptor($status, $class, null, $this->fieldsFromClass($class, null));
                }
            }
        }

        // Typed payloads can be transported inside a Response or a top-level list.
        $explicitPayload = $responseOf !== null && in_array($returnType, [\Atom\Http\Response::class, "array"], true);
        $unionPayload = $hasTypedError && count($successTypes) === 1 ? $successTypes[0] : null;
        $successType = $unionPayload ?? $returnType;
        $successStatus = $successType !== null && is_subclass_of($successType, ApiResponse::class)
            && $successType::STATUS->value < HttpStatus::BadRequest->value
            ? $successType::STATUS->value
            : null;
        if ($successType === Created::class) {
            $unionPayload = $responseOf ?? Created::class;
        }

        return new ApiEndpointDescriptor(
            $route->getMethods(),
            $route->getFullPath(),
            $route->getName(),
            $route->getTitle(),
            $route->getDescription(),
            $this->handlerName($route->getRouteAction()),
            $route->getController(),
            $route->getMethodName(),
            $explicitPayload ? $responseOf . ($returnType === "array" ? "[]" : "") : ($unionPayload ?? $returnType),
            $this->fieldsFromHandler($handler, $route),
            $explicitPayload
                ? $this->fieldsFromClassName($responseOf, null, [], 0)
                : ($unionPayload !== null
                    ? $this->fieldsFromClassName($unionPayload, $responseOf, [], 0)
                    : $this->fieldsFromReturnType($reflectionType, $responseOf)),
            $errors,
            $successStatus
        );
    }

    private function reflectHandler(RouteAction $action): ReflectionFunctionAbstract
    {
        if ($action->isClosure()) {
            return new ReflectionFunction($action->closure);
        }

        if ($action->controllerType === null || $action->methodName === null) {
            throw new RuntimeException("Controller action must define controller type and method name.");
        }

        return new ReflectionMethod($action->controllerType, $action->methodName);
    }

    /**
     * @return ApiFieldDescriptor[]
     */
    private function fieldsFromHandler(ReflectionFunctionAbstract $handler, RouteEntry $route): array
    {
        $fields = [];
        $routeParameters = $this->routeParameters($route->getFullPath());

        $controller = $route->getController();
        $constructor = $controller === null ? null : (new ReflectionClass($controller))->getConstructor();
        $parameters = [...($constructor?->getParameters() ?? []), ...$handler->getParameters()];

        foreach ($parameters as $parameter) {
            if ($parameter->getAttributes(Inject::class) !== []) {
                continue;
            }

            $target = HydrationTarget::fromParameter($parameter);
            $className = $target->typeName;
            if ($target->source === null && $className !== null && !$target->isBuiltin) {
                $this->dtoFields[$className] ??= $this->fieldsFromDto($className);
                $inputs = $this->dtoFields[$className];
            } else {
                $inputs = [$this->requestField($target, null, in_array($target->name, $routeParameters, true))];
            }

            foreach ($inputs as $field) {
                // A constructor and its action can consume the same request field.
                $key = $field->model . ":" . $field->source . ":" . $field->sourceName;
                if (!isset($fields[$key]) || $field->required) {
                    $fields[$key] = $field;
                }
            }
        }

        return array_values($fields);
    }

    /** @return list<ApiFieldDescriptor> */
    private function fieldsFromDto(string $className): array
    {
        $plan = $this->plans->forDto($className);
        if ($plan === null) {
            return [];
        }

        $fields = [];
        foreach ($plan->targets() as $target) {
            $fields[] = $this->requestField($target, $className);
        }
        return $fields;
    }

    private function requestField(HydrationTarget $target, ?string $model, bool $routeParameter = false): ApiFieldDescriptor
    {
        $rules = $this->validationRules($target->reflection);
        return new ApiFieldDescriptor(
            $target->name,
            $target->source ?? ($routeParameter ? "route" : "auto"),
            $target->sourceName,
            $this->typeName($target->type),
            $target->requiresInput || in_array(Required::class, $rules, true),
            $model,
            $rules
        );
    }

    /**
     * @return ApiFieldDescriptor[]
     */
    private function fieldsFromReturnType(?ReflectionType $type, ?string $responseType): array
    {
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return [];
        }

        $className = $type->getName();
        if (!class_exists($className)) {
            return [];
        }

        $reflection = new ReflectionClass($className);
        if ($reflection->isInternal()) {
            return [];
        }

        return $this->fieldsFromClass($className, $responseType);
    }

    /**
     * @param class-string $className
     * @param array<string, true> $visited
     * @return ApiFieldDescriptor[]
     */
    private function fieldsFromClass(string $className, ?string $responseType, array $visited = [], int $depth = 0): array
    {
        if ($className === PageResult::class || is_a($className, PagedCollection::class, true)) {
            $className = PagePayload::class;
        }

        if ($depth >= self::MAX_SCHEMA_DEPTH || isset($visited[$className])) {
            return [];
        }

        $visited[$className] = true;
        $reflection = new ReflectionClass($className);
        $fields = [];

        foreach ($reflection->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $arrayItemType = $this->arrayItemType($property, $responseType);
            $propertyType = $this->propertyTypeName($property, $arrayItemType);
            $nestedType = $arrayItemType ?? $this->propertyClassName($property);

            $fields[] = new ApiFieldDescriptor(
                $property->getName(),
                "response",
                $property->getName(),
                $propertyType,
                $this->isPropertyRequired($property),
                $className,
                [],
                $nestedType !== null ? $this->fieldsFromClassName($nestedType, $responseType, $visited, $depth + 1) : []
            );
        }

        return $fields;
    }

    /**
     * @param array<string, true> $visited
     * @return ApiFieldDescriptor[]
     */
    private function fieldsFromClassName(string $type, ?string $responseType, array $visited, int $depth): array
    {
        if (!class_exists($type)) {
            return [];
        }

        $reflection = new ReflectionClass($type);
        if ($reflection->isInternal()) {
            return [];
        }

        return $this->fieldsFromClass($type, $responseType, $visited, $depth);
    }

    private function responseType(ReflectionFunctionAbstract $handler): ?string
    {
        $attributes = $handler->getAttributes(ResponseOf::class);

        if ($attributes === []) {
            return null;
        }

        return $attributes[0]->newInstance()->type;
    }

    /**
     * @return ApiErrorResponseDescriptor[]
     */
    private function errorResponses(ReflectionFunctionAbstract $handler): array
    {
        $responses = [];

        foreach ($handler->getAttributes(ErrorResponse::class) as $attribute) {
            $error = $attribute->newInstance();
            $responses[] = new ApiErrorResponseDescriptor(
                $error->status,
                $error->type,
                $error->description,
                $this->fieldsFromClassName($error->type, $this->responseType($handler), [], 0)
            );
        }

        return $responses;
    }

    /**
     */
    private function arrayItemType(ReflectionProperty $property, ?string $responseType): ?string
    {
        if ($property->getName() === "items" && $property->getDeclaringClass()->getName() === PagePayload::class) {
            return $responseType;
        }

        $attributes = $property->getAttributes(ArrayOf::class);
        if ($attributes === []) {
            return null;
        }

        $type = $attributes[0]->newInstance()->type;

        return $type ?? $responseType;
    }

    private function propertyTypeName(ReflectionProperty $property, ?string $arrayItemType): ?string
    {
        if ($arrayItemType !== null) {
            return $this->shortName($arrayItemType) . "[]";
        }

        return $this->typeName($property->getType());
    }

    private function propertyClassName(ReflectionProperty $property): ?string
    {
        $type = $property->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin()) {
            return null;
        }

        return $type->getName();
    }

    private function isPropertyRequired(ReflectionProperty $property): bool
    {
        if ($property->getAttributes(Required::class) !== []) {
            return true;
        }

        return !$property->hasDefaultValue() && !($property->getType()?->allowsNull() ?? true);
    }

    /**
     * @return string[]
     */
    private function validationRules(ReflectionProperty|ReflectionParameter $field): array
    {
        $rules = [];

        foreach ($field->getAttributes(ValidationRuleInterface::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            $rules[] = $attribute->getName();
        }

        return $rules;
    }

    private function typeName(?ReflectionType $type): ?string
    {
        return match (true) {
            $type instanceof ReflectionNamedType => ($type->allowsNull() && $type->getName() !== "mixed" ? "?" : "") . $type->getName(),
            $type instanceof ReflectionUnionType => implode("|", array_map(fn(ReflectionType $type): string => $this->typeName($type) ?? "mixed", $type->getTypes())),
            $type instanceof ReflectionIntersectionType => implode("&", array_map(fn(ReflectionType $type): string => $this->typeName($type) ?? "mixed", $type->getTypes())),
            default => null,
        };
    }

    private function shortName(string $className): string
    {
        $position = strrpos($className, "\\");

        return $position === false ? $className : substr($className, $position + 1);
    }

    private function handlerName(RouteAction $action): string
    {
        if ($action->controllerType !== null && $action->methodName !== null) {
            return $action->controllerType . "::" . $action->methodName;
        }

        return "Closure";
    }

    /**
     * @return string[]
     */
    private function routeParameters(string $path): array
    {
        $names = [];
        foreach (explode("/", $path) as $segment) {
            $parameter = Router::parseParameter($segment);
            if ($parameter !== null) {
                $names[] = $parameter["name"];
            }
        }
        return $names;
    }
}
