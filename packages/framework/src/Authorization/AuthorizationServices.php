<?php

declare(strict_types=1);

namespace Atom\Authorization;

use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderInterface;
use Atom\Identity\AuthenticatorInterface;

final readonly class AuthorizationServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        $bindings->bind(Gate::class)
            ->toFactory(static fn(Injector $injector, InjectionContext $context): Gate => new Gate(
                $injector->get(AuthenticatorInterface::class, $context),
                static fn(string $class): object => $injector->get($class, $context)
            ))
            ->scoped();
    }
}
