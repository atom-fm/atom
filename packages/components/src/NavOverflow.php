<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class NavOverflow implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $id;
    public string $label = "Navigation";
    public string $appearance = "";
    public string $class = "";

    /** @var list<array{label: string, href: string, active?: bool, disabled?: bool, keep?: bool}> */
    public array $items = [];

    public function render(): string
    {
        $links = "";
        $menu = "";
        foreach ($this->items as $item) {
            $disabled = $item["disabled"] ?? false;
            $current = ($item["active"] ?? false) && !$disabled;
            $attributes = [
                "href" => $disabled ? null : $item["href"],
                "aria-current" => $current ? "page" : null,
                "aria-disabled" => $disabled ? "true" : null,
            ];
            $class = ["active" => $current, "disabled" => $disabled];
            $label = Html::escape($item["label"]);
            $links .= Html::tag("a", [
                "class" => Html::classes("nav-link text-nowrap", $class),
                "data-atom-nav-keep" => $item["keep"] ?? false,
                ...$attributes,
            ], $label);
            $menu .= Html::tag("a", ["class" => Html::classes("dropdown-item", $class), ...$attributes], $label);
        }

        $more = Html::tag("button", [
            "type" => "button",
            "class" => "nav-link dropdown-toggle text-nowrap d-none",
            "popovertarget" => $this->id,
            "hidden" => true,
        ], "More");
        $popover = Html::tag("div", [
            "class" => "dropdown-menu atom-dropdown-menu",
            "popover" => "auto",
            "id" => $this->id,
        ], $menu);
        $nav = Html::tag("nav", [
            "class" => Html::classes("nav", $this->appearance === "tabs" ? "nav-tabs" : "nav-pills"),
            "aria-label" => $this->label,
        ], $links . $more . $popover);

        return Html::tag("atom-nav-overflow", Html::mergeAttributes([
            "class" => Html::classes("d-block", $this->class),
        ], $this->attributes->all()), $nav);
    }
}
