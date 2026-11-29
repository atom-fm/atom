<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class InputGroup implements ComponentInterface
{
    public ?Fragment $content = null;
    public ?Fragment $prefix = null;
    public ?Fragment $suffix = null;
    public AttributeBag $attributes;
    public string $class = "";

    public function render(): string
    {
        $content = $this->adornment($this->prefix);
        $content .= $this->content?->render() ?? "";
        $content .= $this->adornment($this->suffix);

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("input-group", $this->class),
        ], $this->attributes->all()), $content);
    }

    private function adornment(?Fragment $fragment): string
    {
        if ($fragment === null) {
            return "";
        }

        return Html::tag(
            "span",
            ["class" => "input-group-text"],
            $fragment->render()
        );
    }
}
