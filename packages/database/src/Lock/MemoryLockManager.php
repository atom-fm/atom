<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

final class MemoryLockManager implements LockManagerInterface
{
    /** @var array<string, true> */
    private array $held = [];

    public function acquire(string $name): ?Lock
    {
        if (isset($this->held[$name])) {
            return null;
        }

        $this->held[$name] = true;

        return new Lock(function () use ($name): void {
            unset($this->held[$name]);
        });
    }
}
