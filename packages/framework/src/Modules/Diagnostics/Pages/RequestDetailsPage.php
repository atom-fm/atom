<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Hydrator\Attributes\FromRoute;

final class RequestDetailsPage extends DiagnosticsPage
{
    public string $title { get => $this->summary === null ? "Request details" : "Request #" . $this->summary["id"]; }
    /** @var array<string, mixed>|null */
    public private(set) ?array $summary = null;
    /** @var list<array<string, mixed>> */
    public private(set) array $queries = [];
    /** @var list<array<string, mixed>> */
    public private(set) array $logs = [];
    /** @var list<array<string, mixed>> */
    public private(set) array $exceptions = [];

    public function __construct(#[FromRoute] private readonly string $id, private readonly Response $response) {}

    protected function load(DiagnosticStore $store, Request $request, float $from, float $until): void
    {
        $this->filters = RequestsPage::readFilters($request);
        $this->backUrl = $this->base . "/requests" . $this->historyUrl(page: $request->query()->int("page", 1));
        $id = filter_var($this->id, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if ($id === false || ($this->summary = $store->request($id)) === null) {
            $this->response->status(HttpStatus::NotFound);
            return;
        }

        $this->queries = $store->slowQueries($id, limit: 100);
        $this->logs = $store->logs($id, limit: 100);
        $this->exceptions = $store->exceptions($id, limit: 20);
    }
}
