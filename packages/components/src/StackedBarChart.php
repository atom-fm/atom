<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class StackedBarChart implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var list<array{label: string, color: string, values: list<int|float>}> */
    public array $series = [];
    /** @var list<int> */
    public array $hidden = [];
    /** @var list<string> */
    public array $xLabels = [];
    public ?float $max = null;
    public bool $showAxes = false;
    public bool $showGrid = false;
    public bool $tooltipData = false;
    public string $label = "";
    public string $class = "";

    public function render(): string
    {
        $totals = [];
        $fixedMax = $this->max !== null && is_finite($this->max) && $this->max > 0 ? $this->max : null;
        $largest = $fixedMax ?? 1;
        if ($fixedMax === null) {
            foreach ($this->series as $series) {
                foreach ($series["values"] as $value) {
                    if (is_finite($value)) {
                        $largest = max($largest, $value);
                    }
                }
            }
        }
        foreach ($this->series as $series) {
            foreach ($series["values"] as $index => $value) {
                $totals[$index] = ($totals[$index] ?? 0) + $this->normalized($value, $largest);
            }
        }
        if ($totals === []) {
            return "";
        }

        $max = $fixedMax === null ? (max($totals) ?: 1) : 1;
        $axisMax = $max * $largest;
        $left = $this->showAxes ? 5 + (int) ceil(4.5 * strlen((string) round($axisMax, 2))) : 0;
        $right = $this->showAxes ? 306 : 320;
        $top = $this->showAxes ? 9 : 4;
        $bottom = $this->showAxes ? 139 : 112;
        $step = ($right - $left) / count($totals);
        $width = $step * ($this->showAxes ? 0.52 : 0.72);
        $plotHeight = $bottom - $top;
        $guides = $this->guides($left, $right, $top, $bottom, $step, count($totals), $axisMax);
        $offsets = [];
        $bars = "";
        $tooltipSeries = [];
        foreach ($this->series as $seriesIndex => $series) {
            if (in_array($seriesIndex, $this->hidden, true)) {
                continue;
            }
            $color = preg_match('/^[a-z][a-z0-9-]*$/D', $series["color"]) === 1 ? $series["color"] : "primary";
            if ($this->tooltipData) {
                $tooltipSeries[] = [
                    "label" => $series["label"],
                    "color" => $color,
                    "values" => array_map(static fn (int|float $value): int|float => is_finite($value) ? max(0, $value) : 0, $series["values"]),
                ];
            }
            foreach ($series["values"] as $index => $value) {
                $offset = $offsets[$index] ?? 0;
                $height = min($plotHeight - $offset, $plotHeight * ($this->normalized($value, $largest) / $max));
                $offsets[$index] = $offset + $height;
                if ($height > 0) {
                    $bars .= Html::tag("rect", [
                        "x" => $left + $step * $index + ($step - $width) / 2,
                        "y" => $bottom - $offsets[$index],
                        "width" => $width,
                        "height" => $height,
                        "fill" => "var(--tblr-" . $color . ", var(--tblr-primary))",
                        "data-chart-index" => $this->tooltipData ? $index : null,
                    ]);
                }
            }
        }

        return Html::tag("svg", Html::mergeAttributes([
            "class" => Html::classes("d-block w-100", $this->class),
            "viewBox" => $this->showAxes ? "0 0 320 160" : "0 0 320 116",
            "role" => "img",
            "aria-label" => $this->label === "" ? "Stacked bar chart" : $this->label,
            "data-chart-tooltip" => $this->tooltipData ? json_encode([
                "labels" => $this->xLabels,
                "series" => $tooltipSeries,
            ], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) : null,
        ], $this->attributes->all()), $guides . $bars);
    }

    private function guides(int $left, int $right, int $top, int $bottom, float $step, int $count, float $max): string
    {
        if (!$this->showAxes && !$this->showGrid) {
            return "";
        }

        $lines = "";
        $labels = "";
        for ($tick = 0; $tick <= 5; $tick++) {
            $y = $bottom - ($bottom - $top) * $tick / 5;
            if ($this->showGrid) {
                $lines .= Html::tag("line", ["x1" => $left, "x2" => $right, "y1" => $y, "y2" => $y]);
            }
            if ($this->showAxes) {
                $labels .= Html::tag("text", [
                    "x" => $left - 5, "y" => $y + 3, "text-anchor" => "end",
                ], (string) round($max / 5 * $tick, 2));
            }
        }

        $stride = (int) ceil($count / 10);
        for ($index = 0; $index < $count; $index += $stride) {
            $x = $left + $step * ($index + 0.5);
            if ($this->showGrid) {
                $lines .= Html::tag("line", ["x1" => $x, "x2" => $x, "y1" => $top, "y2" => $bottom]);
            }
            if ($this->showAxes && isset($this->xLabels[$index])) {
                $labels .= Html::tag("text", ["x" => $x, "y" => $bottom + 13, "text-anchor" => "middle"], Html::escape($this->xLabels[$index]));
            }
        }

        return ($lines === "" ? "" : Html::tag("g", [
            "stroke" => "var(--tblr-border-color)", "stroke-dasharray" => "2 2", "stroke-width" => 0.5,
        ], $lines)) . ($labels === "" ? "" : Html::tag("g", [
            "fill" => "var(--tblr-secondary-color)", "font-size" => 8,
        ], $labels));
    }

    private function normalized(float $value, float $largest): float
    {
        return is_finite($value) ? min($largest, max(0, $value)) / $largest : 0;
    }
}
