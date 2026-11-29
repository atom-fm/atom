<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class SelectField extends FieldEntry
{
    /** @var iterable<mixed> */
    public iterable $options = [];
    public string $optionValue = "value";
    public string $optionText = "text";
    /** @var string|list<string|int>|null */
    public string|array|null $value = null;
    public bool $multiple = false;
    public bool $floating = false;

    public function render(): string
    {
        if ($this->multiple) {
            $label = $this->label === "" ? "" : Html::tag("label", [
                "class" => "form-label",
                "for" => $this->fieldId(),
            ], Html::escape($this->label));
            return Html::tag("div", [], $label . $this->renderControl() . $this->help() . $this->error());
        }

        return $this->floating && $this->label !== ""
            ? $this->floatingField($this->renderControl())
            : parent::render();
    }

    protected function renderControl(): string
    {
        return Html::tag("select", Html::mergeAttributes([
            "id" => $this->fieldId(),
            "name" => $this->multiple && !str_ends_with($this->name, "[]") ? $this->name . "[]" : $this->name,
            "multiple" => $this->multiple,
            "class" => Html::classes("form-select", $this->fieldClass()),
            ...$this->validationAttributes(),
        ], $this->attributes->all()), $this->optionsHtml());
    }

    private function optionsHtml(): string
    {
        $html = "";
        $value = $this->value ?? $this->boundValue();
        $values = $this->multiple && is_array($value) ? $value : [$value];
        $selected = array_map(static fn (mixed $item): string => (string) $item, array_filter($values, is_scalar(...)));
        if (!$this->multiple && $selected === []) {
            $selected = [""];
        }

        foreach ($this->options as $key => $option) {
            $value = FieldOption::part($option, $this->optionValue, $key);
            $text = FieldOption::part($option, $this->optionText, $value);

            $disabled = is_array($option) ? ($option["disabled"] ?? false) : ($option->disabled ?? false);
            $html .= $this->optionHtml($value, $text, in_array((string) $value, $selected, true), $disabled === true);
        }

        return $html;
    }

    private function optionHtml(mixed $value, mixed $text, bool $selected, bool $disabled): string
    {
        return Html::tag("option", [
            "value" => (string) $value,
            "selected" => $selected,
            "disabled" => $disabled,
        ], Html::escape($text));
    }
}
