<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Pages;

use Atom\Diagnostics\DiagnosticStore;
use Atom\Http\Request;

final class OverviewPage extends DiagnosticsPage
{
    private const int BUCKETS = 24;

    public string $title { get => "Overview"; }
    public private(set) int $total = 0;
    public private(set) string $average = "—";
    public private(set) int $slow = 0;
    public private(set) int $maximum = 1;
    public private(set) string $gradient = "";
    /** @var array<string, int> */
    public private(set) array $statuses = ["success" => 0, "redirects" => 0, "client" => 0, "server" => 0];
    /** @var array<string, string> */
    public private(set) array $labels = [
        "success" => "2xx Success", "redirects" => "3xx Redirect",
        "client" => "4xx Client error", "server" => "5xx Server error", "informational" => "1xx Information",
    ];
    /** @var list<array<string, mixed>> */
    public private(set) array $recent = [];
    /** @var list<array{time: string, count: int, height: float}> */
    public private(set) array $bars = [];
    /** @var list<string> */
    public private(set) array $ticks = [];

    protected function load(DiagnosticStore $store, Request $request, float $from, float $until): void
    {
        $activity = $store->activity($from, $until, self::BUCKETS);
        $this->total = (int) array_sum(array_column($activity, "total"));
        if ($this->total === 0) {
            return;
        }

        $this->recent = $store->recentRequests($from, $until);
        $this->average = number_format(array_sum(array_column($activity, "duration")) / $this->total, 1);
        $this->slow = (int) array_sum(array_column($activity, "slow"));

        $this->buildActivityChart($activity, $from, $until);
        $this->buildStatusChart($activity);
    }

    /** @param list<array<string, int|float>> $activity */
    private function buildActivityChart(array $activity, float $from, float $until): void
    {
        $counts = array_column($activity, "total", "bucket");
        $this->maximum = (int) max($counts);
        $interval = ($until - $from) / self::BUCKETS;
        $tickEvery = intdiv(self::BUCKETS, 4);
        $tickFormat = $this->window === "7d" ? "M j" : "H:i";

        for ($i = 0; $i < self::BUCKETS; $i++) {
            $time = (int) ($from + $interval * $i);
            $count = (int) ($counts[$i] ?? 0);
            $this->bars[] = [
                "time" => date("M j, H:i:s", $time),
                "count" => $count,
                "height" => 100.0 * $count / $this->maximum,
            ];
            if ($i % $tickEvery === 0) {
                $this->ticks[] = date($tickFormat, $time);
            }
        }
        $this->ticks[] = "Now";
    }

    /** @param list<array<string, int|float>> $activity */
    private function buildStatusChart(array $activity): void
    {
        $stops = [];
        $cumulative = 0;
        $start = 0;
        foreach (array_keys($this->labels) as $key) {
            $count = (int) array_sum(array_column($activity, $key));
            if ($count === 0) {
                continue;
            }

            $this->statuses[$key] = $count;
            $cumulative += $count;
            $end = round(100 * $cumulative / $this->total, 4);
            $stops[] = "var(--diag-{$key}) {$start}% {$end}%";
            $start = $end;
        }
        $this->gradient = implode(", ", $stops);
    }
}
