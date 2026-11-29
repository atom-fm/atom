<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Accordion implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $id;
    public bool $multiple = false;
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "id" => $this->id,
            "class" => Html::classes("accordion", $this->class),
        ], $this->attributes->all()), $this->content?->render([
            "accordionGroup" => $this->multiple ? "" : $this->id,
        ]) ?? "");
    }
}
