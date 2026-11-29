<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class SidebarGroup implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $label = "";
    public string $class = "";

    public function render(): string
    {
        $content = $this->label === ""
            ? ""
            : Html::tag("div", ["class" => "px-2 text-secondary text-uppercase small fw-semibold"], Html::escape($this->label));

        $content .= Html::tag("div", ["class" => "atom-sidebar-group__items d-grid gap-1"], $this->content?->render() ?? "");

        return Html::tag("section", Html::mergeAttributes([
            "class" => Html::classes("d-grid gap-1", $this->class),
        ], $this->attributes->all()), $content);
    }
}
