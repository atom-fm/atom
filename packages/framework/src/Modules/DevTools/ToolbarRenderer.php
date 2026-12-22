<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Atom\Application;
use Atom\Diagnostics\RequestProfile;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Page\PageRouteMetadata;
use Atom\Profiler\ProfileSpan;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderer;
use Atom\View\Templates;

/** @internal */
final readonly class ToolbarRenderer
{
    public function __construct(private Application $app) {}

    public function render(Request $request, Response $response, RequestProfile $profile): string
    {
        $queries = $profile->queries;
        $profiler = $this->app->getProfiler();
        $elapsed = $profiler->totalMs();
        $origin = hrtime(true) / 1_000_000_000 - $elapsed / 1000;
        $memory = memory_get_usage();
        $peak = memory_get_peak_usage();
        $timeline = $this->timeline($profiler->spans(), $origin, $elapsed);
        $summary = $profiler->summary();
        $entry = $this->app->getCurrentRoute()?->getRouteEntry();
        $page = $entry?->getMetadataOfType(PageRouteMetadata::class);
        $handler = match (true) {
            $page instanceof PageRouteMetadata => $page->pageClass,
            $entry === null => "No matched route",
            $entry->getController() === null => "Closure",
            default => $entry->getController() . "::" . $entry->getMethodName(),
        };
        $path = __DIR__ . "/Toolbar.atom.html";
        $template = Templates::remember($path, static fn() => (new ViewParser())->parseFile($path));
        $css = file_get_contents(__DIR__ . "/toolbar.css");
        $script = $queries === null ? "" : "<script>(() => {\n"
            . file_get_contents(__DIR__ . "/../editor-links.js") . "\n"
            . file_get_contents(__DIR__ . "/queries.js") . "\n})();</script>";
        return "<style>" . $css . "</style>" . (new ViewRenderer())->render($template, [
            "method" => $request->getMethod(),
            "route" => $entry?->getFullPath() ?? "Unmatched",
            "name" => $entry?->getName() ?? "Unnamed",
            "handler" => $handler,
            "status" => $response->getStatus(),
            "reason" => $response->getReasonPhrase(),
            "elapsed" => $elapsed,
            "queries" => $queries,
            "logs" => $profile->logs,
            "views" => $profile->views,
            "timeline" => $timeline,
            "spans" => $summary,
            "memory" => number_format($memory / 1048576, 2) . " MiB",
            "peak" => number_format($peak / 1048576, 2) . " MiB",
            "limit" => ini_get("memory_limit"),
        ]) . $script;
    }

    /**
     * @param list<ProfileSpan> $spans
     * @return list<array{name: string, start: float, duration: float, style: string}>
     */
    private function timeline(array $spans, float $origin, float $elapsed): array
    {
        // Spans are recorded when they finish, so children can precede their parents.
        usort($spans, static fn(ProfileSpan $a, ProfileSpan $b): int =>
            $a->startedAt <=> $b->startedAt ?: $b->endedAt() <=> $a->endedAt());

        $rows = [];
        $ends = [];
        $scale = 100 / max($elapsed, 0.001);
        foreach ($spans as $span) {
            $end = $span->endedAt();
            if ($end === null) {
                continue;
            }
            while ($ends !== [] && end($ends) < $end) {
                array_pop($ends);
            }
            $start = max(0, ($span->startedAt - $origin) * 1000);
            $duration = $span->durationMs();
            $rows[] = [
                "name" => $span->name,
                "start" => $start,
                "duration" => $duration,
                "style" => sprintf("--depth:%d;--start:%.4F%%;--duration:%.4F%%", count($ends), $start * $scale, $duration * $scale),
            ];
            $ends[] = $end;
        }
        return $rows;
    }
}
