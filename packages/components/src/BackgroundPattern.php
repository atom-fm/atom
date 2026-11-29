<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class BackgroundPattern implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $pattern = "dots";
    public string $color = "";
    public string $size = "";
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes(match ($this->pattern) {
                "diagonal", "diagonal-2", "dots", "rectangles", "lines", "lines-vertical", "grid", "grid-diagonal",
                "blueprint", "cross-dots", "circles", "diagonal-stripes", "diagonal-stripes-2", "zigzag",
                "vertical-stripes", "horizontal-stripes", "transparent" => "bg-pattern-" . $this->pattern,
                default => "bg-pattern-dots",
            }, match ($this->color) {
                "primary", "secondary", "success", "info", "warning", "danger",
                "blue", "azure", "indigo", "purple", "pink", "red", "orange", "yellow", "lime", "green", "teal", "cyan" => "bg-pattern-" . $this->color,
                default => "",
            }, match ($this->size) {
                "sm", "md", "lg", "xl" => "bg-pattern-" . $this->size,
                default => "",
            }, $this->class),
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
