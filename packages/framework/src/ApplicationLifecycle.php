<?php

declare(strict_types=1);

namespace Atom;

use Closure;
use LogicException;
use Throwable;

/** Register durable callbacks before boot. Only outer requests trigger application hooks. */
final class ApplicationLifecycle
{
    /** @var list<Closure(Application): void> */
    private array $boot = [];
    /** @var list<Closure(RequestScope): void> */
    private array $start = [];
    /** @var list<Closure(RequestScope): void> */
    private array $end = [];
    /** @var list<Closure(Application): void> */
    private array $shutdown = [];
    private bool $sealed = false;

    /** @param Closure(Application): void $callback */
    public function onBoot(Closure $callback): void
    {
        $this->assertRegistering();
        $this->boot[] = $callback;
    }

    /** @param Closure(RequestScope): void $callback */
    public function onRequestStart(Closure $callback): void
    {
        $this->assertRegistering();
        $this->start[] = $callback;
    }

    /** @param Closure(RequestScope): void $callback */
    public function onRequestEnd(Closure $callback): void
    {
        $this->assertRegistering();
        $this->end[] = $callback;
    }

    /** @param Closure(Application): void $callback */
    public function onShutdown(Closure $callback): void
    {
        $this->assertRegistering();
        $this->shutdown[] = $callback;
    }

    private function assertRegistering(): void
    {
        if ($this->sealed) {
            throw new LogicException("Register lifecycle hooks before boot. Use RequestScope::defer() during a request.");
        }
    }

    /** @internal Roll back only registrations made by this initialization attempt. */
    public function checkpoint(): Closure
    {
        $before = clone $this;
        return function (Application $app) use ($before): void {
            $this->sealed = true;
            try {
                self::unwind(array_slice($this->shutdown, count($before->shutdown)), $app);
            } finally {
                $this->boot = $before->boot;
                $this->start = $before->start;
                $this->end = $before->end;
                $this->shutdown = $before->shutdown;
                $this->sealed = false;
            }
        };
    }

    /** @internal */
    public function boot(Application $app): void
    {
        $this->sealed = true;
        foreach ($this->boot as $callback) {
            $callback($app);
        }
        $this->boot = [];
    }

    /** @internal */
    public function start(RequestScope $scope): void
    {
        // Register first so per-request cleanup runs before shared services reset.
        if ($this->end !== []) {
            $scope->defer(fn() => self::unwind($this->end, $scope));
        }
        foreach ($this->start as $callback) {
            $callback($scope);
        }
    }

    /** @internal */
    public function shutdown(Application $app): void
    {
        $this->sealed = true;
        $callbacks = $this->shutdown;
        $this->boot = $this->start = $this->end = $this->shutdown = [];
        self::unwind($callbacks, $app);
    }

    /**
     * @template T of Application|RequestScope
     * @param list<Closure(T): void> $callbacks
     * @param T $owner
     */
    private static function unwind(array $callbacks, Application|RequestScope $owner): void
    {
        $failure = null;
        for ($i = count($callbacks) - 1; $i >= 0; --$i) {
            try {
                $callbacks[$i]($owner);
            } catch (Throwable $error) {
                $failure ??= $error;
            }
        }
        if ($failure !== null) {
            throw $failure;
        }
    }
}
