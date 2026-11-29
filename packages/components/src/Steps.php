<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class Steps implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var list<string> */
    public array $items = [];
    public int $active = 1;
    public bool $numbers = false;
    public bool $vertical = false;
    public string $label = "Progress";
    public string $class = "";

    public function render(): string
    {
        $active = max(1, min($this->active, count($this->items)));
        $content = "";
        foreach ($this->items as $index => $item) {
            $number = $index + 1;
            $label = Html::escape($item);
            if ($number < $active) {
                $label .= Html::tag("span", ["class" => "visually-hidden"], " (completed)");
            }
            $content .= Html::tag("li", [
                "class" => Html::classes("step-item", ["active" => $number === $active]),
                "aria-current" => $number === $active ? "step" : null,
            ], $label);
        }

        return Html::tag("ol", Html::mergeAttributes([
            "class" => Html::classes("steps", ["steps-counter" => $this->numbers, "steps-vertical" => $this->vertical], $this->class),
            "aria-label" => $this->label,
        ], $this->attributes->all()), $content);
    }
}
