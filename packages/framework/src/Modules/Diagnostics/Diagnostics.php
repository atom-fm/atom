<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics;

final class Diagnostics
{
    public static function module(
        string $database = "@root/storage/diagnostics.sqlite",
        int $slowQueryMs = 100,
        int $retentionDays = 7
    ): DiagnosticsModule {
        return new DiagnosticsModule($database, $slowQueryMs, $retentionDays);
    }
}
