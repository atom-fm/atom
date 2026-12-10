<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

final readonly class JsonStateSerializer implements StateSerializerInterface
{
    public function serialize(object $model): string
    {
        $state = [];

        foreach ($this->properties($model) as $property) {
            if (!$property->isInitialized($model)) {
                continue;
            }

            $state[$property->getName()] = $property->getValue($model);
        }

        if ($state === []) {
            return "";
        }

        $json = json_encode($state, JSON_UNESCAPED_SLASHES);

        return $json === false ? "" : $this->encode($json);
    }

    public function deserialize(object $model, ?string $state): void
    {
        if ($state === null || trim($state) === "") {
            return;
        }

        $json = $this->decode($state);
        $values = json_decode($json, true);

        if (!is_array($values)) {
            return;
        }

        foreach ($this->properties($model) as $property) {
            $name = $property->getName();
            if (array_key_exists($name, $values)) {
                $property->setValue($model, $this->restoreValue($model, $property, $values[$name]));
            }
        }
    }

    /**
     * @return ReflectionProperty[]
     */
    private function properties(object $model): array
    {
        $reflection = new ReflectionClass($model);
        $properties = [];

        foreach ($reflection->getProperties() as $property) {
            if ($property->isStatic() || $property->getAttributes(State::class, ReflectionAttribute::IS_INSTANCEOF) === []) {
                continue;
            }

            $property->setAccessible(true);
            $properties[] = $property;
        }

        return $properties;
    }

    private function restoreValue(object $model, ReflectionProperty $property, mixed $value): mixed
    {
        $type = $property->getType();
        if (!$type instanceof ReflectionNamedType || $type->isBuiltin() || !is_array($value)) {
            return $value;
        }

        $className = $type->getName();
        if (!class_exists($className)) {
            return $value;
        }

        $instance = $property->isInitialized($model) ? $property->getValue($model) : null;
        if (!$instance instanceof $className) {
            $reflection = new ReflectionClass($className);
            $constructor = $reflection->getConstructor();
            $instance = $constructor === null || $constructor->getNumberOfRequiredParameters() === 0
                ? $reflection->newInstance()
                : $reflection->newInstanceWithoutConstructor();
        }

        $reflection = new ReflectionClass($className);
        foreach ($reflection->getProperties() as $field) {
            if ($field->isStatic() || $field->isReadOnly()) {
                continue;
            }

            $fieldName = $field->getName();
            if (!array_key_exists($fieldName, $value)) {
                continue;
            }

            $field->setAccessible(true);
            $field->setValue($instance, $value[$fieldName]);
        }

        return $instance;
    }

    private function encode(string $json): string
    {
        return rtrim(strtr(base64_encode($json), "+/", "-_"), "=");
    }

    private function decode(string $state): string
    {
        $state = strtr($state, "-_", "+/");
        $padding = strlen($state) % 4;

        if ($padding > 0) {
            $state .= str_repeat("=", 4 - $padding);
        }

        return base64_decode($state, true) ?: "";
    }
}
