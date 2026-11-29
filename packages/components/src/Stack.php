<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Stack implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $gap = "";
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("d-grid", LayoutClasses::gap($this->gap), $this->class),
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
