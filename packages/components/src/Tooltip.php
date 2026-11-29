<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Tooltip implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $id;
    public string $text = "";
    public string $placement = "top";
    public string $class = "";

    public function render(): string
    {
        $tooltip = Html::tag("span", [
            "id" => $this->id,
            "class" => "tooltip show bs-tooltip-auto atom-tooltip",
            "popover" => "manual",
            "role" => "tooltip",
        ], Html::tag("span", ["class" => "tooltip-arrow", "aria-hidden" => "true"])
            . Html::tag("span", ["class" => "tooltip-inner d-block"], Html::escape($this->text)));

        return Html::tag("span", Html::mergeAttributes([
            "class" => Html::classes("d-inline-flex", $this->class),
            "data-atom-tooltip" => $this->placement,
        ], $this->attributes->all()), ($this->content?->render() ?? "") . $tooltip);
    }
}
