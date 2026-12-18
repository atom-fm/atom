<?php

declare(strict_types=1);

namespace Atom\Database\Lock;

interface LockManagerInterface
{
    public function acquire(string $name): ?Lock;
}
