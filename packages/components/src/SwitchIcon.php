<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class SwitchIcon implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $offIcon = null;
    public ?Fragment $onIcon = null;
    public string $label;
    public string $transition = "";
    public bool $pressed = false;
    public bool $loading = false;
    public bool $disabled = false;
    public string $class = "";

    public function render(): string
    {
        $off = $this->offIcon?->render() ?? "";
        $on = $this->onIcon?->renderOr($off) ?? $off;
        $transition = match ($this->transition) {
            "fade", "scale", "flip", "slide-up", "slide-down", "slide-start", "slide-end" => "switch-icon-" . $this->transition,
            default => "",
        };

        return Html::tag("button", Html::mergeAttributes([
            "type" => "button",
            "class" => Html::classes("switch-icon", $transition, [
                "active" => $this->pressed,
                "switch-icon-loading" => $this->loading,
            ], $this->class),
            "aria-label" => $this->label,
            "aria-pressed" => $this->pressed ? "true" : "false",
            "aria-busy" => $this->loading ? "true" : null,
            "disabled" => $this->disabled || $this->loading,
            "data-atom-switch-icon" => true,
        ], $this->attributes->all()),
            Html::tag("span", ["class" => "switch-icon-a", "aria-hidden" => "true"], $off)
            . Html::tag("span", ["class" => "switch-icon-b", "aria-hidden" => "true"], $on));
    }
}
