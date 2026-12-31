<?php

declare(strict_types=1);

namespace Atom\Session;

use Atom\Di\Bindings;
use Atom\Di\ServiceProviderInterface;

final readonly class SessionServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        $bindings->type(SessionInterface::class, NativeSession::class)->scoped();

        $bindings->type(FlashBag::class)->scoped();
    }
}
