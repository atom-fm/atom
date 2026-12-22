<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

/** @internal One set of collectors per dispatch, shared by the toolbar and history. */
final readonly class RequestProfile
{
    public LogBuffer $logs;
    public ViewLog $views;
    public float $startedAt;
    private int $start;

    public function __construct(string $root, public ?QueryLog $queries, bool $toolbar = true)
    {
        $this->startedAt = microtime(true);
        $this->start = hrtime(true);
        $this->logs = new LogBuffer();
        $this->views = new ViewLog($root, $toolbar);
    }

    public function elapsedMs(): float
    {
        return (hrtime(true) - $this->start) / 1_000_000;
    }
}
