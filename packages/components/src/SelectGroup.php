<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\Support\Paths;
use Atom\View\Html;
use Atom\View\Icons\IconRegistry;

final class SelectGroup extends FieldEntry
{
    /** @var list<array{value: string, text: string, icon?: string, disabled?: bool}> */
    public array $options = [];

    /** @var string|list<string>|null */
    public string|array|null $value = null;
    public bool $multiple = false;
    public bool $pills = false;

    public function __construct(private ?Paths $paths = null, private ?IconRegistry $icons = null)
    {
    }

    public function render(): string
    {
        $legend = $this->label === "" ? "" : Html::tag("legend", ["class" => "form-label"], Html::escape($this->label));
        return Html::tag("fieldset", Html::mergeAttributes([
            "aria-describedby" => $this->describedBy(),
            "aria-invalid" => $this->hasError() ? "true" : null,
        ], $this->attributes->all()), $legend . $this->renderControl() . $this->help() . $this->error());
    }

    protected function renderControl(): string
    {
        $value = $this->value ?? $this->boundValue();
        $values = $this->multiple && is_array($value) ? $value : [$value];
        $selected = array_map(static fn (mixed $item): string => (string) $item, array_filter($values, is_scalar(...)));
        $name = $this->multiple && !str_ends_with($this->name, "[]") ? $this->name . "[]" : $this->name;
        $items = "";
        foreach ($this->options as $option) {
            $input = Html::voidTag("input", [
                "type" => $this->multiple ? "checkbox" : "radio",
                "name" => $name,
                "value" => $option["value"],
                "class" => "form-selectgroup-input",
                "checked" => in_array($option["value"], $selected, true),
                "disabled" => $option["disabled"] ?? false,
            ]);
            $text = Html::escape($option["text"]);
            if (!empty($option["icon"])) {
                $icon = Icon::from($option["icon"], $this->paths, $this->icons);
                $icon->class = "me-1";
                $text = Html::tag("span", ["aria-hidden" => "true"], $icon->render()) . $text;
            }
            $items .= Html::tag("label", ["class" => "form-selectgroup-item"], $input
                . Html::tag("span", ["class" => "form-selectgroup-label"], $text));
        }

        return Html::tag("div", [
            "class" => Html::classes("form-selectgroup", ["form-selectgroup-pills" => $this->pills], $this->class),
        ], $items);
    }
}
