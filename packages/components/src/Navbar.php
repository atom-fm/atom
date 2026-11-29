<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Navbar implements ComponentInterface
{
    public ?Fragment $brand = null;
    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public AttributeBag $attributes;
    public string $label = "Application";
    public string $class = "";

    public function render(): string
    {
        $content = "";
        if ($this->brand !== null) {
            $content .= Html::tag("div", ["class" => "navbar-brand d-flex flex-wrap align-items-center gap-2 m-0"], $this->brand->render());
        }
        if ($this->content !== null) {
            $content .= Html::tag("div", ["class" => "d-flex flex-wrap align-items-center flex-grow-1 gap-2 text-secondary"], $this->content->render());
        }
        if ($this->actions !== null) {
            $content .= Html::tag("div", ["class" => "atom-navbar__actions d-flex flex-wrap align-items-center gap-2"], $this->actions->render());
        }

        return Html::tag("nav", Html::mergeAttributes([
            "class" => Html::classes("navbar gap-3 px-3 py-2", $this->class),
            "aria-label" => $this->label,
        ], $this->attributes->all()), $content);
    }
}
