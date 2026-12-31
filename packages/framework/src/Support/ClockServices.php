<?php

declare(strict_types=1);

namespace Atom\Support;

use Atom\Di\Bindings;
use Atom\Di\ServiceProviderInterface;
use Psr\Clock\ClockInterface;

final readonly class ClockServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        if (!$bindings->has(ClockInterface::class)) {
            $bindings->type(ClockInterface::class, SystemClock::class)->singleton();
        }
    }
}
