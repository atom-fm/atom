<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\Fragment;
use Atom\View\Html;

final class Popover implements ComponentInterface
{
    public AttributeBag $attributes;
    public ?Fragment $content = null;
    public string $id;
    public string $text = "Show details";
    public string $title = "";
    public string $placement = "bottom";
    public string $class = "";

    public function render(): string
    {
        $trigger = Html::tag("button", Html::mergeAttributes([
            "type" => "button",
            "class" => Html::classes("btn btn-outline-secondary", $this->class),
            "popovertarget" => $this->id,
        ], $this->attributes->all()), Html::escape($this->text));
        $headingId = $this->id . "-title";
        $heading = $this->title === "" ? "" : Html::tag("div", ["id" => $headingId, "class" => "popover-header"], Html::escape($this->title));
        $body = Html::tag("div", ["class" => "popover-body"], $this->content?->render() ?? "");

        return $trigger . Html::tag("div", [
            "id" => $this->id,
            "class" => "popover atom-popover",
            "popover" => "auto",
            "data-placement" => $this->placement,
            "role" => "group",
            "aria-labelledby" => $this->title === "" ? null : $headingId,
            "aria-label" => $this->title === "" ? $this->text : null,
        ], $heading . $body);
    }
}
