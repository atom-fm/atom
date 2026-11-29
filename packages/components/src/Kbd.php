<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Kbd implements ComponentInterface
{
    public ?Fragment $content = null;
    public AttributeBag $attributes;
    public string $text = "";
    public string $size = "md";
    public string $class = "";

    public function render(): string
    {
        $content = $this->content?->renderOr(Html::escape($this->text)) ?? Html::escape($this->text);

        return Html::tag("kbd", Html::mergeAttributes([
            "class" => Html::classes(match ($this->size) {
                "sm" => "small",
                "lg" => "fs-4",
                default => "",
            }, $this->class),
        ], $this->attributes->all()), $content);
    }
}
