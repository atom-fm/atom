<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Spinner implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $label = "Loading";
    public string $variant = "primary";
    public string $size = "md";
    public string $class = "";

    public function render(): string
    {
        $label = Html::tag("span", ["class" => "visually-hidden"], Html::escape($this->label));

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("spinner-border atom-spinner-motion", match ($this->variant) {
                "success" => "text-success",
                "warning" => "text-warning",
                "danger" => "text-danger",
                "neutral" => "text-secondary",
                default => "text-primary",
            }, match ($this->size) {
                "sm" => "spinner-border-sm",
                "lg" => "atom-spinner-lg",
                default => "atom-spinner-md",
            }, $this->class),
            "role" => "status",
        ], $this->attributes->all()), $label);
    }
}
