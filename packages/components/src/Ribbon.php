<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Ribbon implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $text = "";
    public string $variant = "primary";
    public bool $top = false;
    public string $class = "";

    public function render(): string
    {
        $variant = match ($this->variant) {
            "secondary", "success", "info", "warning", "danger" => $this->variant,
            default => "primary",
        };
        $text = Html::escape($this->text);

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes(
                "ribbon",
                ["ribbon-top" => $this->top],
                "bg-" . $variant . " text-" . $variant . "-fg",
                $this->class,
            ),
        ], $this->attributes->all()), $this->content?->renderOr($text) ?? $text);
    }
}
