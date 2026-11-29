<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class ScrollSpy implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $label = "On this page";
    public string $class = "";
    public string $bodyClass = "";

    /** @var list<array{id: string, label: string}> */
    public array $sections = [];

    public function render(): string
    {
        $links = "";
        foreach ($this->sections as $index => $section) {
            $links .= Html::tag("a", [
                "class" => Html::classes("nav-link", ["active" => $index === 0]),
                "href" => "#" . rawurlencode($section["id"]),
                "aria-current" => $index === 0 ? "location" : null,
                "data-atom-spy-target" => $section["id"],
            ], Html::escape($section["label"]));
        }

        $nav = Html::tag("nav", ["class" => "nav nav-pills flex-sm-column", "aria-label" => $this->label], $links);
        $body = Html::tag("div", [
            "class" => Html::classes("overflow-auto", $this->bodyClass),
            "tabindex" => "0",
            "role" => "region",
            "aria-label" => $this->label . " content",
            "data-atom-spy-body" => true,
        ], $this->content?->render() ?? "");

        return Html::tag("atom-scroll-spy", Html::mergeAttributes([
            "class" => Html::classes("row g-3", $this->class),
        ], $this->attributes->all()), Html::tag("div", ["class" => "col-12 col-sm-4"], $nav)
            . Html::tag("div", ["class" => "col-12 col-sm-8"], $body));
    }
}
