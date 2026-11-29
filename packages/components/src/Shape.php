<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Shape implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $size = "";
    public string $variant = "";
    public string $class = "";

    public function render(): string
    {
        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("shape", match ($this->size) {
                "xxs", "xs", "sm", "md", "lg", "xl", "2xl" => "shape-" . $this->size,
                default => "",
            }, match ($this->variant) {
                "secondary", "success", "warning", "danger", "info" =>
                    "bg-" . $this->variant . "-subtle text-" . $this->variant . "-emphasis",
                "blue", "azure", "indigo", "purple", "pink", "red", "orange", "yellow", "lime", "green", "teal", "cyan" => "shape-" . $this->variant,
                default => "",
            }, $this->class),
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
