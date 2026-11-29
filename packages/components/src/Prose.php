<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Prose implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("prose", $this->class),
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
