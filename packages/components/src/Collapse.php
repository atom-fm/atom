<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Collapse implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $id;
    public bool $open = false;
    public string $class = "";

    public function render(): string
    {
        return Html::tag("div", Html::mergeAttributes([
            "id" => $this->id,
            "class" => Html::classes("collapse", ["show" => $this->open], $this->class),
            "hidden" => !$this->open,
            "data-atom-collapse" => true,
        ], $this->attributes->all()), $this->content?->render() ?? "");
    }
}
