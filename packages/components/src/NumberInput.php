<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class NumberInput extends FieldEntry
{
    public ?string $value = null;
    public ?string $min = null;
    public ?string $max = null;
    public string $step = "1";
    public string $size = "";

    public function render(): string
    {
        $label = $this->label === "" ? "" : Html::tag("label", [
            "class" => "form-label",
            "for" => $this->fieldId(),
        ], Html::escape($this->label));

        return Html::tag("div", [], $label . $this->renderControl() . $this->help() . $this->error());
    }

    protected function renderControl(): string
    {
        $input = Html::voidTag("input", Html::mergeAttributes([
            "id" => $this->fieldId(),
            "type" => "number",
            "name" => $this->name,
            "value" => $this->value ?? $this->fieldValue(),
            "min" => $this->min,
            "max" => $this->max,
            "step" => $this->step,
            "class" => Html::classes("form-control", $this->fieldClass()),
            ...$this->validationAttributes(),
        ], $this->attributes->all()));

        return Html::tag("atom-number-input", [
            "class" => match ($this->size) {
                "sm" => "number-input-sm",
                "lg" => "number-input-lg",
                default => "",
            },
        ], $this->button("decrement", "Decrease") . $input . $this->button("increment", "Increase"));
    }

    private function button(string $action, string $label): string
    {
        return Html::tag("button", [
            "type" => "button",
            "class" => "btn btn-icon d-none",
            "data-bs-number-input-action" => $action,
            "aria-label" => $this->label === "" ? $label : $label . " " . $this->label,
        ]);
    }
}
