<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\AttributeBag;
use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class SegmentedControl implements ComponentInterface
{
    public AttributeBag $attributes;
    /** @var list<array{value: string, label: string, disabled?: bool}> */
    public array $options = [];
    public string $id;
    public string $name;
    public string $value = "";
    public string $label = "Options";
    public string $change = "";
    public bool $vertical = false;
    public string $class = "";

    public function render(): string
    {
        $content = "";
        foreach ($this->options as $index => $option) {
            $id = $this->id . "-" . ($index + 1);
            $disabled = $option["disabled"] ?? false;
            $content .= Html::voidTag("input", [
                "type" => "radio",
                "class" => "nav-link-input visually-hidden",
                "id" => $id,
                "name" => $this->name,
                "value" => $option["value"],
                "checked" => $option["value"] === $this->value,
                "disabled" => $disabled,
                "atom:change" => $this->change === "" ? null : $this->change,
            ]);
            $content .= Html::tag("label", [
                "for" => $id,
                "class" => Html::classes("nav-link", ["disabled" => $disabled]),
            ], Html::escape($option["label"]));
        }

        return Html::tag("div", Html::mergeAttributes([
            "id" => $this->id,
            "class" => Html::classes("nav nav-segmented atom-segmented", ["nav-segmented-vertical" => $this->vertical], $this->class),
            "role" => "radiogroup",
            "aria-label" => $this->label,
        ], $this->attributes->all()), $content);
    }
}
