<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\Bindings;
use Atom\Di\ServiceProviderInterface;
use Atom\Integration\View\ViewServices;

final readonly class PageServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        (new ViewServices())->register($bindings);

        $bindings->type(PageViewLocator::class)->singleton();

        $bindings->type(PageRenderer::class)->scoped();

        $bindings->type(PageActionHandler::class)->scoped();

        $bindings->type(PageInputHydratorInterface::class, PageInputHydrator::class)->scoped();

        if (!$bindings->has(StateSerializerInterface::class)) {
            $bindings->type(StateSerializerInterface::class, JsonStateSerializer::class)->singleton();
        }

        if (!$bindings->has(PageStateSerializerInterface::class)) {
            $bindings->type(PageStateSerializerInterface::class, JsonPageStateSerializer::class)->scoped();
        }
    }
}
