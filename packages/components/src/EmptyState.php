<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class EmptyState implements ComponentInterface
{
    public ?Fragment $content = null;
    public ?Fragment $illustration = null;
    public ?Fragment $actions = null;
    public AttributeBag $attributes;
    public string $title = "";
    public string $description = "";
    public string $class = "";

    public function render(): string
    {
        $content = "";
        if ($this->illustration !== null) {
            $content .= Html::tag("div", ["class" => "empty-img"], $this->illustration->render());
        }


        if ($this->title !== "") {
            $content .= Html::tag("h2", ["class" => "empty-title"], Html::escape($this->title));
        }

        if ($this->description !== "") {
            $content .= Html::tag("p", ["class" => "text-secondary"], Html::escape($this->description));
        }

        $content .= $this->content?->render() ?? "";

        if ($this->actions !== null) {
            $content .= Html::tag("div", ["class" => "empty-action d-flex flex-wrap justify-content-center gap-2"], $this->actions->render());
        }

        return Html::tag("section", Html::mergeAttributes([
            "class" => Html::classes("empty", $this->class),
        ], $this->attributes->all()), $content);
    }
}
