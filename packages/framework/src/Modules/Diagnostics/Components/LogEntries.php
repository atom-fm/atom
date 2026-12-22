<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Components;

use Atom\Modules\Diagnostics\Pages\DiagnosticsPage;
use Atom\View\Component\TemplateComponent;
use DateTimeImmutable;

final class LogEntries extends TemplateComponent
{
    public ?DiagnosticsPage $page = null;
    /** @var list<array<string, mixed>> */
    public array $logs = [];

    public function time(string $timestamp): string
    {
        return (new DateTimeImmutable($timestamp))->format("M j, H:i:s.v P");
    }

    public function tone(string $level): string
    {
        return match ($level) {
            "emergency", "alert", "critical", "error" => "server",
            "warning" => "client",
            "notice" => "purple",
            "info" => "blue",
            default => "neutral",
        };
    }
}
