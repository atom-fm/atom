<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;

final class SlowQueriesPage extends HistoryPage
{
    public string $title { get => "Slow queries"; }
    /** @var array<string, string> */
    public array $searchFields { get => ["sql" => "SQL", "route" => "Route"]; }

    protected function fetch(DiagnosticStore $store, Request $request, float $from, float $until): array
    {
        $minimum = trim($request->query()->string("min_ms"));
        $minMs = null;
        if (is_numeric($minimum) && is_finite((float) $minimum) && (float) $minimum >= 0) {
            $this->filters["min_ms"] = $minimum;
            $minMs = (float) $minimum;
        }

        return $store->slowQueriesBetween(
            $from, $until, self::FETCH_LIMIT, $this->offset,
            $this->filters["sql"] ?? null, $this->filters["route"] ?? null, $minMs
        );
    }
}
