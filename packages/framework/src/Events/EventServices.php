<?php

declare(strict_types=1);

namespace Atom\Events;

use Atom\Console\ConsoleCommandProviderInterface;
use Atom\Console\ConsoleCommandSources;
use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderInterface;

final readonly class EventServices implements ServiceProviderInterface, ConsoleCommandProviderInterface
{
    public function register(Bindings $bindings): void
    {
        $bindings->bind(EventRegistry::class)->toSelf()->singleton();
        $bindings->bind(EventDispatcher::class)
            ->toFactory(static fn(Injector $injector, InjectionContext $context) => new EventDispatcher(
                $injector->get(EventRegistry::class, $context),
                static fn(string $class): object => $injector->get($class, $context)
            ))
            ->scoped();
    }

    public function consoleCommands(ConsoleCommandSources $commands): void
    {
        $commands->add(__DIR__ . "/Commands", __NAMESPACE__ . "\\Commands");
    }
}
