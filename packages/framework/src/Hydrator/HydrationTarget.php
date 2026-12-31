<?php

declare(strict_types=1);

namespace Atom\Hydrator;

use Atom\Hydrator\Attributes\Raw;
use Atom\Hydrator\Attributes\SourceAttributeInterface;
use Atom\Page\FromQuery;
use Atom\Page\FromRoute;
use Atom\Page\Uri;
use ReflectionAttribute;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;

final class HydrationTarget
{
    public readonly string $name;
    public readonly ?string $typeName;
    public readonly bool $isBuiltin;
    public readonly bool $allowsNull;
    public readonly bool $hasDefaultValue;
    public readonly bool $requiresInput;
    public readonly ?ReflectionType $type;
    public readonly ?string $source;
    public readonly string $sourceName;
    public readonly bool $raw;

    /** @var list<ReflectionAttribute<ValueTransformerInterface>> */
    private readonly array $transformerAttributes;

    // Object defaults belong to the new DTO, never to the cached plan.
    public mixed $defaultValue {
        get => $this->hasDefaultValue ? $this->reflection->getDefaultValue() : null;
    }

    /** @var list<ValueTransformerInterface> */
    public array $transformers {
        get {
            $transformers = [];
            foreach ($this->transformerAttributes as $attribute) {
                $transformers[] = $attribute->newInstance();
            }
            return $transformers;
        }
    }

    private function __construct(
        public readonly ReflectionProperty|ReflectionParameter $reflection,
        public readonly ?ReflectionProperty $property
    ) {
        $this->name = $reflection->getName();
        $type = $reflection->getType();
        $this->type = $type;
        $this->typeName = $type instanceof ReflectionNamedType ? $type->getName() : null;
        $this->isBuiltin = $type instanceof ReflectionNamedType && $type->isBuiltin();
        $this->allowsNull = $type?->allowsNull() ?? true;
        $this->hasDefaultValue = $reflection instanceof ReflectionProperty
            ? $reflection->hasDefaultValue()
            : $reflection->isDefaultValueAvailable();
        $this->requiresInput = !$this->allowsNull && !$this->hasDefaultValue
            && !($reflection instanceof ReflectionParameter && $reflection->isVariadic());

        $sourceAttribute = self::sourceAttribute($reflection);
        $this->source = $sourceAttribute instanceof Uri ? "uri" : $sourceAttribute?->source();
        $this->sourceName = ($sourceAttribute instanceof Uri ? $sourceAttribute->name : $sourceAttribute?->name())
            ?? $this->name;
        $this->raw = $reflection->getAttributes(Raw::class) !== [];
        $this->transformerAttributes = $reflection->getAttributes(ValueTransformerInterface::class, ReflectionAttribute::IS_INSTANCEOF);
    }

    public static function fromProperty(ReflectionProperty $property): self
    {
        return new self($property, $property);
    }

    public static function fromParameter(ReflectionParameter $parameter): self
    {
        return new self($parameter, null);
    }

    public function setValue(object $instance, mixed $value): void
    {
        if ($this->property === null) {
            throw new \LogicException("Hydration target '{$this->name}' is not a property.");
        }

        $this->property->setValue($instance, $value);
    }

    public function hasTransformers(): bool
    {
        return $this->transformerAttributes !== [];
    }

    public static function sourceAttribute(ReflectionProperty|ReflectionParameter $reflection): SourceAttributeInterface|Uri|null
    {
        foreach ($reflection->getAttributes() as $attribute) {
            $name = $attribute->getName();
            if ($name === FromRoute::class) {
                return new Attributes\FromRoute($attribute->newInstance()->name);
            }
            if ($name === FromQuery::class) {
                return new Attributes\FromQuery($attribute->newInstance()->name);
            }
            if ($name === Uri::class || is_a($name, SourceAttributeInterface::class, true)) {
                return $attribute->newInstance();
            }
        }

        return null;
    }
}
