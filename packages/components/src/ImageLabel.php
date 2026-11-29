<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class ImageLabel implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $text = "";
    public string $position = "bottom-end";
    public string $variant = "";
    public bool $iconOnly = false;
    public string $class = "";

    public function render(): string
    {
        $position = match ($this->position) {
            "top-start", "top-end", "bottom-start" => "img-label-" . $this->position,
            default => "",
        };
        $color = match ($this->variant) {
            "primary", "secondary", "success", "info", "warning", "danger" =>
                "bg-" . $this->variant . " text-" . $this->variant . "-fg",
            default => "",
        };
        $text = Html::escape($this->text);

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("img-label", $position, $color, ["img-label-icon" => $this->iconOnly], $this->class),
        ], $this->attributes->all()), $this->content?->renderOr($text) ?? $text);
    }
}
