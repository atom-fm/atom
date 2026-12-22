<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;

final class ExceptionsPage extends HistoryPage
{
    public string $title { get => "Exceptions"; }
    /** @var array<string, string> */
    public array $searchFields { get => ["type" => "Exception type", "file" => "Source file", "route" => "Route"]; }

    protected function fetch(DiagnosticStore $store, Request $request, float $from, float $until): array
    {
        return $store->exceptionsBetween(
            $from, $until, self::FETCH_LIMIT, $this->offset,
            $this->filters["type"] ?? null, $this->filters["file"] ?? null, $this->filters["route"] ?? null
        );
    }
}
