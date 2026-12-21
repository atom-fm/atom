<?php

declare(strict_types=1);

namespace Atom\Hydrator;

use Atom\Hydrator\Exception\HydrationException;

final readonly class RequestHydrator
{
    public function __construct(
        private HydrationPlanFactory $plans = new HydrationPlanFactory(),
        private ValueCoercer $coercer = new ValueCoercer()
    ) {
    }

    public function hydrate(string $className, HydrationContext $context): object
    {
        $plan = $this->plans->for($className);
        $arguments = [];
        foreach ($plan->constructorParameters as $parameter) {
            $arguments[] = $this->bindParameter($parameter, $context, $className);
        }
        $instance = $plan->createInstance($arguments);

        foreach ($plan->properties as $property) {
            $source = $property->source ?? "auto";
            $resolved = $context->resolve($source, $property->sourceName);

            if (!$resolved["found"] && $property->hasDefaultValue) {
                continue;
            }

            $property->setValue(
                $instance,
                $this->coerce($resolved["value"], $context, $property, $className, $source)
            );
        }

        return $instance;
    }

    public function bindParameter(
        HydrationTarget $parameter,
        HydrationContext $context,
        string $handler,
        bool $preserveQueryStrings = false,
        bool $strictJsonIntegers = false,
        ?string $fallbackSource = null
    ): mixed {
        $source = $parameter->source ?? $fallbackSource ?? "auto";
        $resolved = $context->resolve($source, $parameter->sourceName);
        if (!$resolved["found"] && $parameter->hasDefaultValue) {
            return $parameter->defaultValue;
        }

        $preserveString = ($preserveQueryStrings && $source === "query")
            || ($parameter->source === null && $fallbackSource !== null);
        if ($preserveString && $parameter->typeName === "string"
            && !$parameter->hasTransformers() && is_string($resolved["value"])) {
            return $resolved["value"];
        }

        if ($strictJsonIntegers && $parameter->source === "body" && $parameter->typeName === "int"
            && !$parameter->hasTransformers() && $resolved["value"] !== null && !is_int($resolved["value"])) {
            throw new HydrationException(
                "Body field {$parameter->sourceName} must be an integer.",
                fieldPath: $parameter->sourceName,
                source: $source
            );
        }

        return $this->coerce($resolved["value"], $context, $parameter, $handler, $source);
    }

    private function coerce(
        mixed $value,
        HydrationContext $context,
        HydrationTarget $target,
        string $className,
        string $inputSource
    ): mixed {
        try {
            return $this->coercer->coerce(
                $value,
                $target,
                $className,
                fn(string $nestedClass, array $data): object => $this->hydrate(
                    $nestedClass,
                    new HydrationContext(body: $data)
                )
            );
        } catch (HydrationException $exception) {
            if ($exception->fieldPath === null) {
                throw $exception;
            }

            $path = $exception->source === null
                ? $exception->fieldPath
                : "{$target->sourceName}.{$exception->fieldPath}";
            $source = $exception->source !== null && $exception->source !== "body"
                ? $exception->source
                : $context->sourceFor($inputSource, $target->sourceName);

            throw new HydrationException(
                $exception->getMessage(),
                previous: $exception,
                fieldPath: $path,
                source: $source
            );
        }
    }
}
