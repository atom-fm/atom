<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Atom\Http\MiddlewareRegistry;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;

final readonly class DevToolsModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $middlewares = $context->injector->get(MiddlewareRegistry::class);
        if (!in_array(DevToolsMiddleware::class, $middlewares->all(), true)) {
            $context->bindings->value(DevToolsCapture::class, new DevToolsCapture());
            $middlewares->add(DevToolsMiddleware::class);
        }
    }
}
