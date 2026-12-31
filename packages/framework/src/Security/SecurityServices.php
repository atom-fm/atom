<?php

declare(strict_types=1);

namespace Atom\Security;

use Atom\Di\Bindings;
use Atom\Di\ServiceProviderInterface;

final readonly class SecurityServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        $bindings->type(CsrfTokenManagerInterface::class, CsrfTokenManager::class)->scoped();

        $bindings->type(CsrfMiddleware::class)->scoped();

        $bindings->type(SecurityHeadersMiddleware::class)->scoped();
    }
}
