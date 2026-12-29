<?php

declare(strict_types=1);

namespace Atom\Page;

use Closure;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionObject;
use ReflectionType;
use ReflectionUnionType;
use ReflectionProperty;

final readonly class PageActionDispatcher
{
    /** @param class-string|null $hiddenBaseClass Framework actions omitted from diagnostics */
    public function __construct(private ?string $hiddenBaseClass = null) {}

    /**
     * @param PageActionInvokerInterface|(Closure(object, ReflectionMethod): mixed)|null $invoke
     * @param Closure(object): void|null $beforeInvoke Runs after argument checks with the default invoker.
     * @param Closure(ReflectionProperty, PageActionCall): bool|null $missingTarget
     */
    public function dispatch(
        object $model,
        PageActionCall $call,
        string $requestMethod,
        PageActionInvokerInterface|Closure|null $invoke = null,
        ?Closure $missingTarget = null,
        ?Closure $beforeInvoke = null,
    ): ?PageActionInvocation {
        $target = $this->resolveTarget($model, $call, $missingTarget);
        if ($target === null) {
            return null;
        }

        $method = $this->resolveAction(new ReflectionObject($target), $requestMethod, $call);
        if ($invoke instanceof PageActionInvokerInterface) {
            return new PageActionInvocation($target, $method, $invoke->invoke($target, $method, $call));
        }
        if ($invoke !== null) {
            return new PageActionInvocation($target, $method, $invoke($target, $method));
        }

        if (count($call->arguments) < $method->getNumberOfRequiredParameters()
            || (!$method->isVariadic() && count($call->arguments) > $method->getNumberOfParameters())) {
            throw new InvalidPageActionInputException("Wrong number of arguments for page action '{$call->fullName()}'.");
        }

        $parameters = $method->getParameters();
        foreach ($call->arguments as $index => $argument) {
            $parameter = $parameters[min($index, count($parameters) - 1)];
            if ($parameter->isPassedByReference() || !$this->accepts($parameter->getType(), $argument)) {
                throw new InvalidPageActionInputException("Invalid argument for '{$parameter->getName()}'.");
            }
        }

        $beforeInvoke?->__invoke($target);
        return new PageActionInvocation($target, $method, ($method->getClosure($target))(...$call->arguments));
    }

    // Check literal arguments before invocation so TypeErrors inside actions still propagate.
    private function accepts(?ReflectionType $type, mixed $value): bool
    {
        if ($type === null || ($value === null && $type->allowsNull())) {
            return true;
        }
        if ($type instanceof ReflectionUnionType) {
            foreach ($type->getTypes() as $member) {
                if ($this->accepts($member, $value)) {
                    return true;
                }
            }
            return false;
        }
        if ($type instanceof ReflectionIntersectionType) {
            foreach ($type->getTypes() as $member) {
                if (!$this->accepts($member, $value)) {
                    return false;
                }
            }
            return true;
        }
        if (!$type instanceof ReflectionNamedType) {
            return false;
        }

        $name = $type->getName();
        return match ($name) {
            "mixed" => true,
            "string" => is_string($value),
            "int" => is_int($value),
            "float" => is_float($value) || is_int($value),
            "bool" => is_bool($value),
            "true" => $value === true,
            "false" => $value === false,
            "array" => is_array($value),
            "iterable" => is_iterable($value),
            "object" => is_object($value),
            "callable" => !is_string($value) && is_callable($value),
            default => is_object($value) && $value instanceof $name,
        };
    }

    private function resolveTarget(object $page, PageActionCall $call, ?Closure $missingTarget): ?object
    {
        $target = $page;

        foreach ($call->targetPath as $propertyName) {
            $reflection = new ReflectionObject($target);
            if (!$reflection->hasProperty($propertyName)) {
                throw new InvalidPageActionInputException(
                    "Page action target '{$propertyName}' was not found while resolving '{$call->fullName()}' on " .
                    $reflection->getName() . "."
                );
            }

            $property = $reflection->getProperty($propertyName);
            if (!$property->isPublic() || $property->isStatic() || !$property->isInitialized($target)) {
                throw new InvalidPageActionInputException(
                    "Page action target '{$propertyName}' is not available while resolving '{$call->fullName()}' on " .
                    $reflection->getName() . "."
                );
            }

            $value = $property->getValue($target);
            if ($value === null && $missingTarget !== null && $missingTarget($property, $call)) {
                return null;
            }
            if (!is_object($value)) {
                throw new InvalidPageActionInputException(
                    "Page action target '{$propertyName}' must be an object while resolving '{$call->fullName()}' on " .
                    $reflection->getName() . "."
                );
            }

            $target = $value;
        }

        return $target;
    }

    /** @param ReflectionClass<covariant object> $reflection */
    public function resolveAction(ReflectionClass $reflection, string $requestMethod, PageActionCall $call): ReflectionMethod
    {
        $method = strtolower($requestMethod);

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $candidate) {
            foreach ($candidate->getAttributes(PageAction::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $action = $attribute->newInstance();
                $actionName = $action->name ?? $candidate->getName();

                if (strtolower($action->method) === $method && $actionName === $call->name) {
                    return $candidate;
                }
            }
        }

        $methods = $this->availableHttpMethods($reflection, $call->name);
        if ($methods !== []) {
            throw new InvalidPageActionInputException(
                "Page action '{$call->fullName()}' on {$reflection->getName()} is not available for " .
                strtoupper($requestMethod) . ". Available method" . (count($methods) === 1 ? "" : "s") .
                ": " . implode(", ", $methods) . "."
            );
        }

        $actions = $this->availableActionNames($reflection);

        throw new InvalidPageActionInputException(
            "Page action '{$call->fullName()}' was not found on {$reflection->getName()}." .
            ($actions === [] ? "" : " Available actions: " . implode(", ", $actions) . ".")
        );
    }

    public function parse(string $expression): PageActionCall
    {
        return (new PageActionParser())->parse($expression);
    }

    /**
     * @param ReflectionClass<covariant object> $reflection
     * @return string[]
     */
    private function availableActionNames(ReflectionClass $reflection): array
    {
        $names = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $candidate) {
            if ($candidate->getDeclaringClass()->getName() === $this->hiddenBaseClass) {
                continue;
            }

            foreach ($candidate->getAttributes(PageAction::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $action = $attribute->newInstance();
                $names[] = $action->name ?? $candidate->getName();
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * @param ReflectionClass<covariant object> $reflection
     * @return string[]
     */
    private function availableHttpMethods(ReflectionClass $reflection, string $actionName): array
    {
        $methods = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $candidate) {
            if ($candidate->getDeclaringClass()->getName() === $this->hiddenBaseClass) {
                continue;
            }

            foreach ($candidate->getAttributes(PageAction::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $action = $attribute->newInstance();
                if (($action->name ?? $candidate->getName()) === $actionName) {
                    $methods[] = strtoupper($action->method);
                }
            }
        }

        $methods = array_values(array_unique($methods));
        sort($methods);

        return $methods;
    }

}
