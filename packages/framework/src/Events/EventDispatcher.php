<?php

declare(strict_types=1);

namespace Atom\Events;

use Closure;
use LogicException;

final readonly class EventDispatcher
{
    /** @var Closure(class-string): object */
    private Closure $resolve;

    /** @param (Closure(class-string): object)|null $resolve */
    public function __construct(private EventRegistry $events, ?Closure $resolve)
    {
        $this->resolve = $resolve ?? throw new LogicException(
            "Register EventServices in Application::services() before dispatching events."
        );
    }

    public function dispatch(object $event): void
    {
        foreach ($this->events->all()[$event::class] ?? [] as $handler) {
            // Give each listener its own variable in case it takes the event by reference.
            $this->dispatchTo($handler, $event);
        }
    }

    /** @param Closure|array{class-string, string} $handler */
    private function dispatchTo(Closure|array $handler, object $event): void
    {
        if ($handler instanceof Closure) {
            $handler($event);
            return;
        }

        [$class, $method] = $handler;
        $listener = ($this->resolve)($class);
        if (!is_callable([$listener, $method])) {
            throw new LogicException("Event listener {$class}::{$method} must be public and callable.");
        }
        $listener->$method($event);
    }
}
