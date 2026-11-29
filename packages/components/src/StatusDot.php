<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class StatusDot implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $variant = "neutral";
    public string $size = "md";
    public string $label = "";
    public string $class = "";
    public bool $animated = false;

    public function render(): string
    {
        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("status-dot", match ($this->variant) {
                "primary", "success", "info", "warning", "danger" => "bg-" . $this->variant,
                default => "",
            }, match ($this->size) {
                "sm" => "atom-status-dot-sm",
                "lg" => "atom-status-dot-lg",
                default => "",
            }, ["status-dot-animated" => $this->animated], $this->class),
            "role" => $this->label !== "" ? "img" : null,
            "aria-label" => $this->label,
            "aria-hidden" => $this->label === "" ? "true" : null,
        ], $this->attributes->all()), "");
    }
}
