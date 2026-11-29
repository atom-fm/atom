<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class MiniBarChart implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var list<int|float> */
    public array $values = [];
    public string $label = "";
    public string $class = "";

    public function render(): string
    {
        $values = array_values(array_filter($this->values, static fn (mixed $value): bool =>
            ChartValue::isFinite($value) && $value >= 0
        ));
        if ($values === []) {
            return "";
        }

        $max = max($values) ?: 1;
        $step = 240 / count($values);
        $width = $step * 0.62;
        $bars = "";
        foreach ($values as $index => $value) {
            $height = 52 * ($value / $max);
            $bars .= Html::tag("rect", [
                "x" => $step * $index + ($step - $width) / 2,
                "y" => 56 - $height,
                "width" => $width,
                "height" => $height,
            ]);
        }

        return Html::tag("svg", Html::mergeAttributes([
            "class" => Html::classes("d-block w-100", $this->class),
            "viewBox" => "0 0 240 56",
            "fill" => "var(--tblr-primary)",
            "role" => "img",
            "aria-label" => $this->label === "" ? "Bar chart" : $this->label,
        ], $this->attributes->all()), $bars);
    }
}
