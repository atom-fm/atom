<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Atom\Diagnostics\DiagnosticMiddleware;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;

final readonly class DevToolsModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        DiagnosticMiddleware::register($context);
        $context->bind(Toolbar::class)->toSelf()->singleton();
    }
}
