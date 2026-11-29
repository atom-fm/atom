<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class MockupBrowser implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public ?Fragment $addressIcon = null;
    public string $url = "";
    public string $size = "";
    public string $class = "";
    public string $bodyClass = "";

    public function render(): string
    {
        $toolbar = Html::tag("span", ["class" => "mockup-browser-controls", "aria-hidden" => "true"]);
        if ($this->url !== "") {
            $icon = $this->addressIcon === null ? "" : Html::tag("span", [
                "class" => "d-inline-flex flex-shrink-0",
                "aria-hidden" => "true",
            ], $this->addressIcon->render());
            $toolbar .= Html::tag("div", ["class" => "mockup-browser-url px-5"],
                $icon . Html::tag("span", [], Html::escape($this->url)));
        }

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("mockup-browser", ["mockup-browser-sm" => $this->size === "sm"], $this->class),
        ], $this->attributes->all()),
            Html::tag("div", ["class" => "mockup-browser-toolbar"], $toolbar)
            . Html::tag("div", ["class" => Html::classes("mockup-browser-body", $this->bodyClass)], $this->content?->render() ?? ""));
    }
}
