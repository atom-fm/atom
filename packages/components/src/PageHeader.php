<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class PageHeader implements ComponentInterface
{
    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public AttributeBag $attributes;
    public string $title = "";
    public string $description = "";
    public string $class = "";

    public function render(): string
    {
        $main = Html::tag("div", ["class" => "col"], $this->mainContent());
        $actions = $this->actions === null
            ? ""
            : Html::tag("div", ["class" => "col-auto ms-auto atom-page-header__actions"], $this->actions->render());

        return Html::tag("header", Html::mergeAttributes([
            "class" => Html::classes("page-header m-0", $this->class),
        ], $this->attributes->all()), Html::tag("div", ["class" => "row g-2 align-items-center"], $main . $actions));
    }

    private function mainContent(): string
    {
        $content = "";

        if ($this->title !== "") {
            $content .= Html::tag("h1", ["class" => "page-title"], Html::escape($this->title));
        }

        if ($this->description !== "") {
            $content .= Html::tag("p", ["class" => "text-secondary mt-1 mb-0"], Html::escape($this->description));
        }

        return $content . ($this->content?->render() ?? "");
    }
}
