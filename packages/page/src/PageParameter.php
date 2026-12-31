<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionNamedType;
use ReflectionProperty;

/** A public input declared on a page, independent of any host request object. */
final readonly class PageParameter
{
    public function __construct(
        public string $property,
        public string $name,
        public string $source,
        public string $type,
        public bool $required,
    ) {}

    public static function fromProperty(ReflectionProperty $property): ?self
    {
        $sources = [FromRoute::class => "route", FromQuery::class => "query", Uri::class => "uri"];
        $field = null;
        foreach ($property->getAttributes() as $attribute) {
            $source = $sources[$attribute->getName()] ?? null;
            if ($source === null) {
                continue;
            }
            $type = $property->getType();
            if ($field || !$property->isPublic() || $property->isStatic() || $property->isReadOnly()
                || $property->isPrivateSet() || $property->isProtectedSet()
                || !$type instanceof ReflectionNamedType || !in_array($type->getName(), ["int", "string"], true)) {
                throw new PageDiscoveryException(
                    "Expected one binding on a writable public int or string: {$property->class}::\${$property->name}."
                );
            }
            $field = new self(
                $property->name,
                $attribute->newInstance()->name ?? $property->name,
                $source,
                $type->getName(),
                !$type->allowsNull() && !$property->hasDefaultValue(),
            );
        }
        return $field;
    }

    public function parse(mixed $value, string $source): int|string
    {
        if ($this->type === "int") {
            $text = is_int($value) ? (string) $value : $value;
            if (is_string($text) && (string) (int) $text === $text && ($source !== "route" || (int) $text >= 0)) {
                return (int) $text;
            }
        } elseif (is_string($value) && ($source !== "route" || $value !== "")) {
            return $value;
        }
        throw new InvalidPageParameterException($source, $this->name);
    }
}
