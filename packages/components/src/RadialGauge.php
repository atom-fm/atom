<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class RadialGauge implements ComponentInterface
{
    public AttributeBag $attributes;
    public float $value = 0;
    public string $label = "";
    public string $class = "";

    public function render(): string
    {
        $value = is_finite($this->value) ? round(max(0, min(100, $this->value)), 1) : 0;
        $label = $this->label === "" ? "Progress" : $this->label;
        $arc = [
            "d" => "M 33 105 A 54 54 0 1 1 127 105",
            "pathLength" => 100,
            "fill" => "none",
            "stroke-width" => 6,
            "stroke-linecap" => "round",
        ];
        $content = Html::tag("path", $arc + ["stroke" => "var(--tblr-border-color)"]);
        if ($value > 0) {
            $content .= Html::tag("path", $arc + [
                "stroke" => "var(--tblr-primary)",
                "stroke-dasharray" => $value . " 100",
            ]);
        }
        $content .= Html::tag("text", [
            "x" => 80,
            "y" => 85,
            "text-anchor" => "middle",
            "font-size" => 24,
            "font-weight" => 700,
            "fill" => "currentColor",
        ], $value . "%");

        return Html::tag("svg", Html::mergeAttributes([
            "class" => Html::classes("img-fluid d-block mx-auto", $this->class),
            "viewBox" => "0 0 160 116",
            "width" => 180,
            "role" => "img",
            "aria-label" => $label . ": " . $value . "%",
        ], $this->attributes->all()), $content);
    }
}
