<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Progress implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?float $value = null;
    /** @var list<array{value: int|float, color?: string}> */
    public array $segments = [];
    public float $max = 100;
    public string $label = "";
    public bool $showValue = false;
    public bool $striped = false;
    public bool $animated = false;
    public string $variant = "primary";
    public string $size = "md";
    public string $class = "";

    public function render(): string
    {
        $max = is_finite($this->max) && $this->max > 0 ? $this->max : 100;
        $segmented = $this->segments !== [];
        if ($segmented) {
            $value = 0.0;
            $bar = "";
            foreach ($this->segments as $segment) {
                $amount = $segment["value"];
                if (!is_finite($amount) || $amount <= 0) {
                    continue;
                }
                $amount = min($amount, $max - $value);
                if ($amount <= 0) {
                    break;
                }
                $bar .= $this->bar($amount, $max, $segment["color"] ?? $this->variant);
                $value += $amount;
            }
        } else {
            $value = $this->value === null || !is_finite($this->value) ? null : max(0, min($this->value, $max));
            $bar = $this->bar($value, $max, $this->variant);
        }
        $header = $this->header($value, $max);

        $progress = Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("progress", match ($this->size) {
                "sm" => "progress-sm",
                "lg" => "progress-lg",
                default => "",
            }, ["progress-separated" => $segmented], $this->class),
            "role" => "progressbar",
            "aria-valuemin" => 0,
            "aria-valuemax" => $max,
            "aria-valuenow" => $value,
            "aria-label" => $this->label === "" ? "Progress" : $this->label,
        ], $this->attributes->all()), $bar);

        return Html::tag("div", ["class" => "atom-progress-field"], $header . $progress);
    }

    private function bar(?float $value, float $max, string $variant): string
    {
        $color = match ($variant) {
            "secondary", "info", "success", "warning", "danger" => "bg-" . $variant,
            "neutral" => "bg-secondary",
            default => "bg-primary",
        };

        return Html::tag("div", [
            "class" => Html::classes("progress-bar", $color, [
                "progress-bar-indeterminate" => $value === null,
                "progress-bar-striped" => $value !== null && ($this->striped || $this->animated),
                "progress-bar-animated" => $value !== null && $this->animated,
            ]),
            "style" => $value === null ? null : "width: " . (($value / $max) * 100) . "%;",
        ]);
    }

    private function header(?float $value, float $max): string
    {
        if ($this->label === "" && !$this->showValue) {
            return "";
        }

        $content = $this->label === ""
            ? ""
            : Html::tag("span", ["class" => "atom-progress__label"], Html::escape($this->label));

        if ($this->showValue && $value !== null) {
            $percentage = (int) round(($value / $max) * 100);
            $content .= Html::tag("span", ["class" => "atom-progress__value"], $percentage . "%");
        }

        return Html::tag("div", ["class" => "atom-progress__header"], $content);
    }
}
