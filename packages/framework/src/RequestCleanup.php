<?php

declare(strict_types=1);

namespace Atom;

use Closure;
use LogicException;
use Throwable;

final class RequestCleanup
{
    /** @var list<Closure(): void> */
    private array $callbacks = [];

    private bool $closed = false;
    private bool $running = false;

    public function isClosed(): bool
    {
        return $this->closed;
    }

    /** @param Closure(): void $callback */
    public function defer(Closure $callback): void
    {
        if ($this->closed) {
            throw new LogicException("Cannot defer work after request cleanup.");
        }
        $this->callbacks[] = $callback;
    }

    /** @internal */
    public function run(): void
    {
        if ($this->running || $this->closed) {
            return;
        }
        $this->running = true;
        $failure = null;
        while (($callback = array_pop($this->callbacks)) !== null) {
            try {
                $callback();
            } catch (Throwable $exception) {
                $failure ??= $exception;
            }
        }
        $this->running = false;
        $this->closed = true;
        if ($failure !== null) {
            throw $failure;
        }
    }
}
