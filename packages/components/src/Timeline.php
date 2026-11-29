<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Timeline implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $label = "";
    public bool $simple = false;
    public string $class = "";

    public function render(): string
    {
        return Html::tag("ul", Html::mergeAttributes([
            "class" => Html::classes("timeline mb-0", ["timeline-simple" => $this->simple], $this->class),
            "role" => "list",
            "aria-label" => $this->label,
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
