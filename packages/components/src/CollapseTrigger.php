<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class CollapseTrigger implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $targets;
    public string $text = "Toggle panel";
    public bool $expanded = false;
    public string $class = "";

    public function render(): string
    {
        $text = Html::escape($this->text);

        return Html::tag("button", Html::mergeAttributes([
            "type" => "button",
            "class" => Html::classes("btn btn-outline-secondary", $this->class),
            "aria-controls" => $this->targets,
            "aria-expanded" => $this->expanded ? "true" : "false",
            "data-atom-collapse-trigger" => true,
        ], $this->attributes->all()), $this->content?->renderOr($text) ?? $text);
    }
}
