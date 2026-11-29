<?php

declare(strict_types=1);

namespace Atom\Components;

use ReflectionClass;
use ReflectionMethod;

/** Checks the public instance methods a caller can invoke. */
final class StructuralType
{
    /** @param class-string $interface */
    public static function matches(object $object, string $interface): bool
    {
        if ($object instanceof $interface) {
            // The type is loaded. Keep concrete class names outside this interface-only API.
            return interface_exists($interface, false);
        }
        if (!interface_exists($interface)) {
            return false;
        }

        foreach ((new ReflectionClass($interface))->getMethods() as $expected) {
            if (!method_exists($object, $expected->name)) {
                return false;
            }
            $actual = new ReflectionMethod($object, $expected->name);
            if (!$actual->isPublic() || $actual->isStatic() || $expected->isStatic()
                || $actual->getNumberOfRequiredParameters() > $expected->getNumberOfRequiredParameters()
                || (!$actual->isVariadic() && ($expected->isVariadic()
                    || $actual->getNumberOfParameters() < $expected->getNumberOfParameters()))) {
                return false;
            }

            $parameters = $actual->getParameters();
            foreach ($expected->getParameters() as $index => $parameter) {
                $provided = $parameters[min($index, count($parameters) - 1)];
                $type = (string) $provided->getType();
                if ($provided->isPassedByReference() !== $parameter->isPassedByReference()
                    || ($type !== "" && $type !== "mixed" && $type !== (string) $parameter->getType())) {
                    return false;
                }
            }
        }

        return true;
    }
}
