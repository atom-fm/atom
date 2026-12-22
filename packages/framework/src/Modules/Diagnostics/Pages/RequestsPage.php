<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;

final class RequestsPage extends HistoryPage
{
    public string $title { get => "Requests"; }
    /** @var array<string, string> */
    public array $searchFields { get => ["route" => "Route"]; }
    /** @var list<string> */
    public private(set) array $methods = [];
    /** @var list<int> */
    public private(set) array $statuses = [];

    /** @return array<string, string> */
    public static function readFilters(Request $request): array
    {
        $query = $request->query();
        $filters = [];
        $route = trim($query->string("route"));
        $method = strtoupper(trim($query->string("method")));
        $status = $query->string("status");
        if ($route !== "") {
            $filters["route"] = $route;
        }
        if (preg_match("/^[!#$%&'*+.^_`|~0-9A-Z-]+$/D", $method)) {
            $filters["method"] = $method;
        }
        if (preg_match("/^[1-5][0-9]{2}$/D", $status)) {
            $filters["status"] = $status;
        }
        return $filters;
    }

    protected function fetch(DiagnosticStore $store, Request $request, float $from, float $until): array
    {
        $this->filters = self::readFilters($request);
        $method = $this->filters["method"] ?? null;
        $status = isset($this->filters["status"]) ? (int) $this->filters["status"] : null;

        $options = $store->requestFilterOptions($from, $until);
        $methods = array_column($options, "method");
        $statuses = array_column($options, "status");
        if ($method !== null) {
            $methods[] = $method;
        }
        if ($status !== null) {
            $statuses[] = $status;
        }
        $this->methods = array_values(array_unique($methods));
        $this->statuses = array_values(array_unique($statuses));
        sort($this->methods);
        sort($this->statuses);

        return $store->recentRequests(
            $from, $until, self::FETCH_LIMIT, $this->offset,
            $this->filters["route"] ?? null, $method, $status
        );
    }
}
