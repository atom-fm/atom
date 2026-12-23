<?php

declare(strict_types=1);

namespace Atom\Events;

use Atom\Events\Attributes\Listen;
use Closure;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionUnionType;

final class EventRegistry
{
    /** @var array<class-string, list<Closure|array{class-string, string}>> */
    private array $listeners = [];

    /** @param class-string $listener */
    public function register(string $listener): self
    {
        $handlers = [];
        foreach ((new ReflectionClass($listener))->getMethods() as $method) {
            if ($method->getAttributes(Listen::class) === []) {
                continue;
            }
            $name = $method->getName();
            if (!$method->isPublic() || $method->isStatic() || $method->isConstructor()
                || $method->getNumberOfParameters() !== 1 || $method->isVariadic()) {
                throw new InvalidArgumentException(
                    "#[Listen] on {$listener}::{$name} requires a public instance method with one event parameter."
                );
            }

            $type = $method->getParameters()[0]->getType();
            foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $event) {
                if (!$event instanceof ReflectionNamedType || $event->isBuiltin() || $event->allowsNull()
                    || !class_exists($event->getName())) {
                    throw new InvalidArgumentException(
                        "#[Listen] on {$listener}::{$name} requires an event class or a union of event classes."
                    );
                }
                $handlers[] = [$event->getName(), $name];
            }
        }
        if ($handlers === []) {
            throw new InvalidArgumentException("No #[Listen] methods found on {$listener}.");
        }
        foreach ($handlers as [$event, $name]) {
            $this->listeners[$event][] = [$listener, $name];
        }
        return $this;
    }

    /**
     * @param class-string $event
     * @param class-string|Closure|list<class-string|Closure> $listener
     */
    public function listen(string $event, string|Closure|array $listener): self
    {
        $listeners = is_array($listener) ? $listener : [$listener];
        if ($listeners === [] || !array_is_list($listeners)) {
            throw new InvalidArgumentException("Expected a non-empty list of listeners for {$event}.");
        }
        foreach ($listeners as $handler) {
            if (!$handler instanceof Closure && (!is_string($handler) || $handler === "")) {
                throw new InvalidArgumentException("Expected an invokable class name or closure for {$event}.");
            }
        }
        foreach ($listeners as $handler) {
            $this->listeners[$event][] = $handler instanceof Closure ? $handler : [$handler, "__invoke"];
        }
        return $this;
    }

    /** @return array<class-string, list<Closure|array{class-string, string}>> */
    public function all(): array
    {
        return $this->listeners;
    }
}
