<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;
use Atom\Module\ModuleScope;
use Atom\Modules\Diagnostics\Components\Layout;
use Atom\Page\Page;
use Atom\Router\MatchedRoute;
use RuntimeException;

abstract class DiagnosticsPage extends Page
{
    private const array WINDOWS = ["1h" => 3600, "24h" => 86400, "7d" => 604800];

    public ?string $layout = Layout::class;
    public abstract string $title { get; }
    public private(set) string $appBase;
    public private(set) string $base;
    public private(set) string $window;
    public private(set) string $updated;
    public private(set) bool $available = true;
    public private(set) int $threshold;
    public protected(set) int $pageNumber = 1;
    public protected(set) bool $hasMore = false;
    public protected(set) ?string $backUrl = null;
    /** @var array<string, string> */
    public protected(set) array $filters = [];

    public function requestUrl(int $id): string
    {
        $query = $this instanceof RequestsPage ? $this->historyUrl(page: $this->pageNumber) : "?range=" . $this->window;
        return $this->base . "/requests/{$id}" . $query;
    }

    public function historyUrl(?string $range = null, int $page = 1): string
    {
        $params = ["range" => $range ?? $this->window, ...$this->filters];
        if ($page > 1) {
            $params["page"] = $page;
        }
        return "?" . http_build_query($params, "", "&");
    }

    final public function get(DiagnosticStore $store, Request $request, MatchedRoute $route): void
    {
        $scope = $route->getRouteEntry()->getMetadataOfType(ModuleScope::class);
        if (!$scope instanceof ModuleScope) {
            throw new RuntimeException("Diagnostics requires a module mount.");
        }
        $this->appBase = $request->getBasePath();
        $this->base = $this->appBase . rtrim($scope->basePath, "/");
        $range = $request->query()->string("range");
        $this->window = isset(self::WINDOWS[$range]) ? $range : "24h";
        $this->threshold = $store->slowQueryMs;
        $until = microtime(true);
        $this->updated = date("H:i:s T", (int) $until);
        try {
            $this->load($store, $request, $until - self::WINDOWS[$this->window], $until);
        } catch (RuntimeException) {
            $this->available = false;
        }
    }

    abstract protected function load(DiagnosticStore $store, Request $request, float $from, float $until): void;
}
