<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Dropdown implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $id;
    public string $text = "Actions";
    public string $size = "";
    public string $appearance = "";
    public string $class = "";
    public string $menuClass = "";

    public function render(): string
    {
        $plain = $this->appearance === "plain";
        $trigger = Html::tag("button", Html::mergeAttributes([
            "type" => "button",
            "class" => Html::classes($plain
                ? "dropdown-toggle text-secondary border-0 bg-transparent p-0"
                : "btn btn-outline-secondary dropdown-toggle", match ($this->size) {
                "sm" => $plain ? "small" : "btn-sm",
                "lg" => $plain ? "fs-3" : "btn-lg",
                default => "",
            }, $this->class),
            "popovertarget" => $this->id,
        ], $this->attributes->all()), Html::escape($this->text));

        return $trigger . Html::tag("div", [
            "id" => $this->id,
            "class" => Html::classes("dropdown-menu atom-dropdown-menu", $this->menuClass),
            "popover" => "auto",
        ], $this->content?->render() ?? "");
    }
}
