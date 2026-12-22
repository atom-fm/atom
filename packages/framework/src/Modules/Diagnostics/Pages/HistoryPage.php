<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;

abstract class HistoryPage extends DiagnosticsPage
{
    private const int PAGE_SIZE = 20;
    protected const int FETCH_LIMIT = self::PAGE_SIZE + 1;
    protected int $offset;

    /** @var array<string, string> */
    abstract public array $searchFields { get; }
    /** @var list<array<string, mixed>> */
    public private(set) array $rows = [];

    final protected function load(DiagnosticStore $store, Request $request, float $from, float $until): void
    {
        foreach (array_keys($this->searchFields) as $name) {
            $value = trim($request->query()->string($name));
            if ($value !== "") {
                $this->filters[$name] = $value;
            }
        }

        $this->pageNumber = max(1, min($request->query()->int("page", 1), intdiv(PHP_INT_MAX, self::PAGE_SIZE)));
        $this->offset = ($this->pageNumber - 1) * self::PAGE_SIZE;
        // Fetch one extra row to detect an older page without a separate count query.
        $this->rows = $this->fetch($store, $request, $from, $until);
        if (count($this->rows) > self::PAGE_SIZE) {
            $this->hasMore = true;
            array_pop($this->rows);
        }
    }

    /** @return list<array<string, mixed>> */
    abstract protected function fetch(DiagnosticStore $store, Request $request, float $from, float $until): array;
}
