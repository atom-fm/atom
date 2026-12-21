<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

final readonly class DevTools
{
    public static function module(): DevToolsModule
    {
        return new DevToolsModule();
    }
}
