<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Http\Request;
use Atom\Hydrator\Exception\HydrationException;
use Atom\Hydrator\HydrationContext;
use Atom\Hydrator\HydrationPlanFactory;
use Atom\Hydrator\HydrationTarget;
use Atom\Hydrator\ValueCoercer;
use Atom\Router\MatchedRoute;
use Atom\Validation\ValidationError;
use Atom\Validation\ValidationResult;
use DateTimeInterface;
use TypeError;

final readonly class PageInputHydrator implements PageInputHydratorInterface
{
    public function __construct(
        private HydrationPlanFactory $plans = new HydrationPlanFactory(),
        private ValueCoercer $coercer = new ValueCoercer()
    ) {
    }

    public function hydrate(Page $page, Request $request, MatchedRoute $route): void
    {
        $this->hydrateProperties($page, $request, $route);
        $this->hydrateForms($page, $request, $route);
    }

    public function hydrateProperties(Page $page, Request $request, MatchedRoute $route): void
    {
        $page->useUriRoute($route);
        $className = $page::class;
        $context = null;

        foreach ($this->plans->for($className)->properties as $property) {
            if ($property->source === null || $this->isFormModel($property)
                || ($property->source === "body" && $request->getMethod() === "GET")) {
                continue;
            }

            $context ??= HydrationContext::fromRequest($request, $route->getRouteParams());
            ["found" => $found, "value" => $value] = $context->resolve($property->source, $property->sourceName);
            if ($property->hasDefaultValue && (!$found || ($value === null && !$property->allowsNull))) {
                continue;
            }

            try {
                $property->setValue($page, $this->coercer->coerce($value, $property, $className));
            } catch (HydrationException $exception) {
                throw new PageActionException(
                    "Unable to hydrate page input {$className}::{$property->name}. " . $exception->getMessage(),
                    previous: $exception
                );
            }
        }
    }

    public function hydrateForms(Page $page, Request $request, MatchedRoute $route): void
    {
        $context = null;
        foreach ($this->plans->for($page::class)->properties as $property) {
            if ($this->isFormModel($property)) {
                $context ??= HydrationContext::fromRequest($request, $route->getRouteParams());
                $this->hydrateFormModel($page, $property, $context);
            }
        }
    }

    private function isFormModel(HydrationTarget $property): bool
    {
        return $property->reflection->getAttributes(FormModel::class) !== [];
    }

    private function hydrateFormModel(Page $page, HydrationTarget $property, HydrationContext $context): void
    {
        $initialized = $property->property?->isInitialized($page) === true;
        $model = $initialized ? $property->property->getValue($page) : null;

        if ($property->typeName === "array") {
            $property->setValue($page, $this->bindArray($model ?? [], $context->body));
            return;
        }

        $modelClass = $property->typeName;
        if ($modelClass === null || $property->isBuiltin) {
            throw new PageActionException("Form model " . $page::class . "::{$property->name} must be an object or array.");
        }

        if ($initialized && $model === null && $property->allowsNull) {
            return;
        }

        if (!$model instanceof $modelClass) {
            $model = $this->plans->for($modelClass)->createInstance();
        }

        $errors = ValidationResult::valid();
        $this->hydrateFormObject($model, $context, $errors);
        $property->setValue($page, $model);

        if ($errors->failed()) {
            $page->addFormInputErrors($model, $errors);
        }
    }

    /**
     * @param array<array-key, mixed> $model
     * @param array<string, mixed> $body
     * @return array<array-key, mixed>
     */
    private function bindArray(array $model, array $body): array
    {
        $fields = $model === [] ? $body : array_intersect_key($body, $model);
        foreach ($fields as $name => $value) {
            if (!str_starts_with((string) $name, "_")) {
                $model[$name] = $value;
            }
        }

        return $model;
    }

    private function hydrateFormObject(object $model, HydrationContext $context, ValidationResult $errors, string $prefix = ""): void
    {
        foreach ($this->plans->for($model::class)->properties as $field) {
            // Form input may only populate public fields, never private service/context/error state.
            $property = $field->property;
            if ($property?->isPublic() !== true) {
                continue;
            }

            $input = $context->resolve($field->source ?? "body", $field->sourceName);
            if (!$input["found"]) {
                continue;
            }

            $path = $prefix . $field->name;
            try {
                $value = $this->coercer->coerce(
                    $input["value"],
                    $field,
                    $model::class,
                    fn(string $type, array $fields): object => $this->hydrateNestedFormObject(
                        $property->isInitialized($model) ? $property->getValue($model) : null,
                        $type,
                        $fields,
                        $errors,
                        $path
                    )
                );
            } catch (HydrationException) {
                $errors->add(new ValidationError($path, "The field has an invalid value.", "invalid_type"));
                continue;
            }

            try {
                $field->setValue($model, $value);
            } catch (TypeError $exception) {
                if ($property->hasHooks()) {
                    throw $exception;
                }

                $errors->add(new ValidationError($path, "The field has an invalid value.", "invalid_type"));
            }
        }
    }

    /** @param array<string, mixed> $fields */
    private function hydrateNestedFormObject(mixed $current, string $type, array $fields, ValidationResult $errors, string $path): object
    {
        if (is_a($type, DateTimeInterface::class, true)) {
            throw new HydrationException("A date cannot be hydrated from nested form fields.");
        }

        if (!$current instanceof $type) {
            $plan = $this->plans->for($type);
            $constructor = $plan->reflection->getConstructor();
            if (!$plan->reflection->isInstantiable() || ($constructor !== null && $constructor->getNumberOfRequiredParameters() > 0)) {
                throw new HydrationException("The nested form object must be initialized before binding.");
            }
            $current = $plan->createInstance();
        }

        $this->hydrateFormObject($current, new HydrationContext(body: $fields), $errors, $path . ".");

        return $current;
    }
}
