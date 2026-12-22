<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

use Atom\Modules\DiagnosticPath;
use Atom\View\ViewObserverInterface;

/** @internal */
final class ViewLog implements ViewObserverInterface
{
    public private(set) int $templateCount = 0;
    public private(set) int $componentCount = 0;
    public private(set) int $hits = 0;
    public private(set) int $misses = 0;

    /** @var array<string, array{count: int, ms: float, hits: int, misses: int}> */
    public private(set) array $templates = [];

    /** @var array<string, array{count: int, ms: float}> */
    public private(set) array $components = [];

    public function __construct(private readonly string $root, private readonly bool $toolbar = true) {}

    public function cacheLookup(string $path, bool $hit): void
    {
        if (!$this->toolbar) {
            return;
        }

        $name = $this->template($path);
        if ($hit) {
            $this->hits++;
            $this->templates[$name]["hits"]++;
        } else {
            $this->misses++;
            $this->templates[$name]["misses"]++;
        }
    }

    public function templateRendered(string $path, float $ms): void
    {
        $this->templateCount++;
        if (!$this->toolbar) {
            return;
        }

        $name = $this->template($path);
        $this->templates[$name]["count"]++;
        $this->templates[$name]["ms"] += $ms;
    }

    public function componentRendered(string $class, float $ms): void
    {
        $this->componentCount++;
        if (!$this->toolbar) {
            return;
        }

        $this->components[$class] ??= ["count" => 0, "ms" => 0.0];
        $this->components[$class]["count"]++;
        $this->components[$class]["ms"] += $ms;
    }

    private function template(string $file): string
    {
        $path = new DiagnosticPath($file, $this->root);
        $name = $path->relative ?? $path->file;
        $this->templates[$name] ??= ["count" => 0, "ms" => 0.0, "hits" => 0, "misses" => 0];
        return $name;
    }
}
