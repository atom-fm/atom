<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;

final class LogsPage extends HistoryPage
{
    public string $title { get => "Logs"; }
    /** @var list<string> */
    public array $levels { get => ["debug", "info", "notice", "warning", "error", "critical", "alert", "emergency"]; }
    public private(set) ?string $level = null;
    /** @var array<string, string> */
    public array $searchFields { get => ["message" => "Message", "context" => "Context", "route" => "Route"]; }

    protected function fetch(DiagnosticStore $store, Request $request, float $from, float $until): array
    {
        $level = strtolower($request->query()->string("level"));
        if (in_array($level, $this->levels, true)) {
            $this->level = $level;
            $this->filters = ["level" => $level, ...$this->filters];
        }

        return $store->logsBetween(
            $from, ceil($until * 1000) / 1000, $this->level, self::FETCH_LIMIT, $this->offset,
            $this->filters["message"] ?? null, $this->filters["context"] ?? null, $this->filters["route"] ?? null
        );
    }
}
