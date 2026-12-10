<?php

declare(strict_types=1);

namespace Atom\Page;

use BackedEnum;
use ReflectionObject;
use ReflectionProperty;

final readonly class UriBindings
{
    public function hasBindings(object $page): bool
    {
        foreach ((new ReflectionObject($page))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getAttributes(Uri::class) !== []) return true;
        }
        return false;
    }

    /**
     * @param array<string, mixed> $values Existing route parameters
     * @param array<string, mixed> $overrides
     * @return array{values: array<string, mixed>, defaults: array<string, mixed>}
     */
    public function collect(object $page, array $values = [], array $overrides = []): array
    {
        $defaults = [];
        $aliases = [];
        foreach ((new ReflectionObject($page))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $attribute = $property->getAttributes(Uri::class)[0] ?? null;
            if ($attribute === null || $property->isStatic() || !$property->isInitialized($page)) continue;
            $name = $attribute->newInstance()->name ?? $property->getName();
            $aliases[$property->getName()] = $name;
            $aliases[$name] = $name;
            $values[$name] = $this->value($property->getValue($page));
            if ($property->hasDefaultValue()) $defaults[$name] = $this->value($property->getDefaultValue());
        }
        foreach ($overrides as $name => $value) {
            $name = $aliases[$name] ?? $name;
            if (!array_key_exists($name, $values)) throw new PageActionException("Unknown URI parameter '{$name}'.");
            $values[$name] = $this->value($value);
        }
        return ["values" => $values, "defaults" => $defaults];
    }

    private function value(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) return $value->value;
        if (is_array($value)) return array_map($this->value(...), $value);
        if ($value === null || is_scalar($value)) return $value;
        throw new PageActionException("URI values must be scalar, arrays, or backed enums.");
    }
}
