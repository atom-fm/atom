<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class FormActions implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $align = "start";
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes(
                "d-flex flex-wrap align-items-center gap-3",
                $this->align === "end" ? "justify-content-end" : "",
                $this->class,
            ),
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
