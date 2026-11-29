<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Sparkline implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var list<int|float> */
    public array $values = [];
    /** @var list<int|float> */
    public array $comparison = [];
    public bool $area = false;
    public bool $flush = false;
    public int $height = 56;
    public string $label = "";
    public string $class = "";

    public function render(): string
    {
        $values = array_values(array_filter($this->values, ChartValue::isFinite(...)));
        if (count($values) < 2) {
            return "";
        }

        $comparison = array_values(array_filter($this->comparison, ChartValue::isFinite(...)));
        $domain = count($comparison) < 2 ? $values : [...$values, ...$comparison];
        $min = min($domain);
        $max = max($domain);
        $scale = max(abs($min), abs($max), 1);
        $range = $max / $scale - $min / $scale;

        $height = max(16, $this->height);
        $content = count($comparison) < 2 ? "" : $this->line($comparison, $min / $scale, $range, $scale, $height, true);
        $content .= $this->line($values, $min / $scale, $range, $scale, $height, false);

        return Html::tag("svg", Html::mergeAttributes([
            "class" => Html::classes("d-block w-100", $this->class),
            "viewBox" => "0 0 240 " . $height,
            "role" => "img",
            "aria-label" => $this->label === "" ? "Trend over time" : $this->label,
        ], $this->attributes->all()), $content);
    }

    /** @param list<int|float> $values */
    private function line(array $values, float $min, float $range, float $scale, int $height, bool $comparison): string
    {
        $points = [];
        $last = count($values) - 1;
        $inset = $this->flush ? 0 : 2;
        foreach ($values as $index => $value) {
            $x = $inset + (240 - 2 * $inset) * $index / $last;
            $y = $range > 0 ? $height - 4 - ($height - 8) * (($value / $scale - $min) / $range) : $height / 2;
            $points[] = sprintf("%.2F,%.2F", $x, $y);
        }

        $linePoints = implode(" ", $points);
        $area = $this->area && !$comparison ? Html::tag("polygon", [
            "points" => $inset . "," . $height . " " . $linePoints . " " . (240 - $inset) . "," . $height,
            "fill" => "var(--tblr-primary)",
            "fill-opacity" => 0.14,
        ]) : "";

        return $area . Html::tag("polyline", [
            "points" => $linePoints,
            "fill" => "none",
            "stroke" => $comparison ? "var(--tblr-secondary-color)" : "var(--tblr-primary)",
            "stroke-width" => $comparison ? 1 : 2,
            "stroke-dasharray" => $comparison ? "3 3" : null,
            "stroke-linecap" => "round",
            "stroke-linejoin" => "round",
            "vector-effect" => "non-scaling-stroke",
        ]);
    }
}
