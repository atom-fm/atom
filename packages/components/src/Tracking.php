<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Tracking implements ComponentInterface
{
    public AttributeBag $attributes;
    public string $id;
    public string $label = "Status history";
    public bool $squares = false;
    public string $class = "";

    /** @var list<array{label: string, variant?: string}> */
    public array $entries = [];

    public function render(): string
    {
        $items = "";
        foreach ($this->entries as $index => $entry) {
            $color = match ($entry["variant"] ?? "") {
                "primary", "secondary", "success", "info", "warning", "danger" => "bg-" . $entry["variant"],
                default => "",
            };
            $tooltip = new Tooltip();
            $tooltip->id = $this->id . "-status-" . ($index + 1);
            $tooltip->text = $entry["label"];
            $tooltip->class = Html::classes("tracking-block focus-ring", $color);
            $tooltip->attributes = new AttributeBag([
                "tabindex" => "0",
                "role" => "img",
                "aria-label" => $entry["label"],
            ]);
            $items .= $tooltip->render();
        }

        return Html::tag("div", Html::mergeAttributes([
            "id" => $this->id,
            "class" => Html::classes("tracking", ["tracking-squares" => $this->squares], $this->class),
            "role" => "group",
            "aria-label" => $this->label,
        ], $this->attributes->all()), $items);
    }
}
