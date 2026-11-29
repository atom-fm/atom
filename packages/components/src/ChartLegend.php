<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class ChartLegend implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var list<array{label: string, color: string}> */
    public array $series = [];
    /** @var list<int> */
    public array $hidden = [];
    public string $action = "";
    public string $label = "Chart series";
    public string $class = "";

    public function render(): string
    {
        $interactive = $this->action !== "";
        $items = "";
        foreach ($this->series as $index => $series) {
            $hidden = in_array($index, $this->hidden, true);
            $item = new Legend();
            $item->text = $series["label"];
            $item->color = $series["color"];
            $item->off = $hidden;
            $item->button = $interactive;
            $item->attributes = new AttributeBag([
                "aria-pressed" => $interactive ? ($hidden ? "false" : "true") : null,
                "atom:action" => $interactive ? str_replace("{series}", (string) $index, $this->action) : null,
            ]);
            $items .= $item->render();
        }

        return Html::tag("div", Html::mergeAttributes([
            "class" => Html::classes("legend-list", $this->class),
            "role" => "group",
            "aria-label" => $this->label,
        ], $this->attributes->all()), $items);
    }
}
