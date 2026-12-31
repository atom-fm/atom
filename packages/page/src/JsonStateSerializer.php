<?php

declare(strict_types=1);

namespace Atom\Page;

use BackedEnum;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

final readonly class JsonStateSerializer implements RawJsonStateSerializerInterface
{
    public function serialize(object $model): string
    {
        $json = $this->serializeJson($model);
        return $json === "" ? "" : $this->encode($json);
    }

    /** Raw JSON for transports that already provide their own encoding. */
    public function serializeJson(object $model): string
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

        return $json === false ? "" : $json;
    }

    public function deserialize(object $model, ?string $state): void
    {
        if ($state === null || trim($state) === "") {
            return;
        }

        $this->deserializeJson($model, $this->decode($state));
    }

    public function deserializeJson(object $model, string $json): void
    {
        $values = json_decode($json, true);

        if (!is_array($values)) {
            return;
        }

        foreach ($this->properties($model) as $property) {
            $name = $property->getName();
            if (array_key_exists($name, $values)) {
                $this->restoreProperty($model, $property, $values[$name]);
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

    private function restoreProperty(object $model, ReflectionProperty $property, mixed $value): void
    {
        $initialized = $property->isInitialized($model);
        $locked = $property->isReadOnly() && $initialized;
        $type = $property->getType();
        if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
            $class = $type->getName();
            if (is_a($class, BackedEnum::class, true) && $value !== null) {
                $value = $class::from($value);
            } elseif (is_array($value) && class_exists($class)) {
                $instance = $initialized ? $property->getValue($model) : null;
                if (!$instance instanceof $class) {
                    if ($locked) {
                        return;
                    }
                    $reflection = new ReflectionClass($class);
                    $constructor = $reflection->getConstructor();
                    $instance = $constructor === null || $constructor->getNumberOfRequiredParameters() === 0
                        ? $reflection->newInstance()
                        : $reflection->newInstanceWithoutConstructor();
                }

                // JSON encodes public fields. Reuse child objects so their private dependencies survive.
                foreach ((new ReflectionClass($instance))->getProperties(ReflectionProperty::IS_PUBLIC) as $field) {
                    $name = $field->getName();
                    if (!$field->isStatic() && array_key_exists($name, $value)) {
                        $this->restoreProperty($instance, $field, $value[$name]);
                    }
                }
                $value = $instance;
            }
        }

        if (!$locked) {
            $property->setValue($model, $value);
        }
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
