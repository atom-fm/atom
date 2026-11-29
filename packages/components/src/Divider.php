<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Divider implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $text = "";
    public string $orientation = "horizontal";
    public string $class = "";

    public function render(): string
    {
        $content = $this->content?->renderOr(Html::escape($this->text)) ?? Html::escape($this->text);

        $vertical = $this->orientation === "vertical";
        $classes = match (true) {
            $vertical && $content !== "" => "atom-divider",
            $vertical => "vr align-self-stretch",
            $content === "" => "border-top w-100",
            default => "hr-text my-0",
        };

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes($classes, $this->class),
            "data-orientation" => $vertical && $content !== "" ? $this->orientation : null,
            "role" => "separator",
            "aria-orientation" => $this->orientation,
        ], $this->attributes->all()), $content);
    }
}
