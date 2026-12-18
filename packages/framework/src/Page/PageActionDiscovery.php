<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

final readonly class PageActionDiscovery
{
    public function __construct(private int $maxDepth = 2)
    {
    }

    /**
     * @param class-string<Page> $pageClass
     * @return string[]
     */
    public function methods(string $pageClass): array
    {
        $methods = [];
        $visited = [];
        foreach ($this->targets($pageClass, 0, $visited) as $target) {
            foreach ($target->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->class === Page::class) {
                    continue;
                }

                foreach ($method->getAttributes(PageAction::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    $verb = strtoupper($attribute->newInstance()->method);
                    $methods[$verb] = $verb;
                }
            }
        }

        return array_values($methods);
    }

    /**
     * @param class-string $className
     * @param array<class-string, int> $visited
     * @return iterable<ReflectionClass<covariant object>>
     */
    private function targets(string $className, int $depth, array &$visited): iterable
    {
        // A shorter path can expose children beyond the previous depth limit.
        $previous = $visited[$className] ?? null;
        if ($previous !== null && $previous <= $depth) {
            return;
        }

        $visited[$className] = $depth;
        $class = new ReflectionClass($className);
        if ($previous === null) {
            yield $class;
        }
        if ($depth >= $this->maxDepth) {
            return;
        }

        foreach ($class->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->isStatic()) {
                continue;
            }

            $type = $property->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin() && class_exists($type->getName())) {
                yield from $this->targets($type->getName(), $depth + 1, $visited);
            }
        }
    }
}
