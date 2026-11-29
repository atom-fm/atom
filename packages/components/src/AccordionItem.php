<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Component\FromContext;
use Atom\View\Html;

final class AccordionItem implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public ?Fragment $icon = null;
    public string $title = "";
    public string $toggle = "";
    public bool $open = false;
    public string $class = "";
    #[FromContext("accordionGroup")]
    public string $group = "";

    public function render(): string
    {
        $toggle = Html::tag("span", [
            "class" => Html::classes("accordion-button-toggle atom-accordion-toggle", [
                "accordion-button-toggle-plus" => $this->toggle === "plus",
            ]),
            "aria-hidden" => "true",
        ]);
        $iconContent = trim($this->icon?->render() ?? "");
        $icon = $iconContent === "" ? "" : Html::tag("span", [
            "class" => "accordion-button-icon",
            "aria-hidden" => "true",
        ], $iconContent);
        $summary = Html::tag("summary", ["class" => "accordion-header atom-accordion-summary"],
            Html::tag("span", ["class" => "accordion-button collapsed"], $icon . Html::escape($this->title) . $toggle));
        $body = Html::tag("div", ["class" => "accordion-body"], $this->content?->render() ?? "");

        return Html::tag("details", Html::mergeAttributes([
            "class" => Html::classes("accordion-item", $this->class),
            "name" => $this->group === "" ? null : $this->group,
            "open" => $this->open,
        ], $this->attributes->all()), $summary . $body);
    }
}
