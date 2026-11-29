<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Panel implements ComponentInterface
{
    use CardSections;

    public ?Fragment $content = null;
    public ?Fragment $actions = null;
    public ?Fragment $footer = null;
    public AttributeBag $attributes;
    public string $title = "";
    public string $description = "";
    public string $class = "";
    public string $padding = "";

    public function render(): string
    {
        $content = "";
        if ($this->title !== "" || $this->description !== "" || $this->actions !== null) {
            $content .= Html::tag("header", ["class" => "card-header align-items-start flex-wrap gap-2"], $this->header());
        }

        $bodyClass = match ($this->padding) {
            "sm" => "p-3",
            "none" => "p-0 atom-panel-flush",
            default => "",
        };
        $content .= $this->renderBody($bodyClass);
        $content .= $this->renderFooter($this->footer, "justify-content-end");

        return Html::tag("section", Html::mergeAttributes([
            "class" => Html::classes("card", $this->class),
        ], $this->attributes->all()), $content);
    }

    private function header(): string
    {
        $content = Html::tag("div", [], $this->headerText("h2"));

        if ($this->actions !== null) {
            $content .= Html::tag("div", ["class" => "ms-auto d-flex flex-wrap align-items-center gap-2"], $this->actions->render());
        }

        return $content;
    }
}
