<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class DataGridItem implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $label = "";
    public string $value = "";
    public string $class = "";

    public function render(): string
    {
        $label = Html::tag("dt", ["class" => "datagrid-title text-break"], Html::escape($this->label));
        $text = Html::escape($this->value);
        $value = Html::tag("dd", ["class" => "datagrid-content text-break"],
            $this->content?->renderOr($text) ?? $text);

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("datagrid-item", $this->class),
        ], $this->attributes->all()), $label . $value);
    }
}
