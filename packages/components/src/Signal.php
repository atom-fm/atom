<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Signal implements ComponentInterface
{
    public AttributeBag $attributes;
    public int $bars = 3;
    public int $level = 0;
    public string $label = "";
    public string $variant = "";
    public string $class = "";

    public function render(): string
    {
        $bars = max(2, min(5, $this->bars));
        $level = max(0, min($bars, $this->level));
        $color = match ($this->variant) {
            "primary", "secondary", "success", "info", "warning", "danger" => "signal-" . $this->variant,
            default => "",
        };
        $content = "";
        for ($index = 0; $index < $bars; $index++) {
            $content .= Html::tag("span", ["class" => Html::classes("signal-bar", ["active" => $index < $level])]);
        }

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("signal", $color, $this->class),
            "role" => "img",
            "aria-label" => $this->label === "" ? "$level of $bars bars" : $this->label,
        ], $this->attributes->all()), $content);
    }
}
