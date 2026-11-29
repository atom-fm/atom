<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class CheckField extends FieldEntry
{
    public string $value = "1";
    public string $uncheckedValue = "0";

    public function render(): string
    {
        $label = $this->label === "" ? "" : Html::tag("span", ["class" => "form-check-label"], Html::escape($this->label));
        $toggle = Html::tag("label", [
            "class" => "form-check",
            "for" => $this->fieldId(),
        ], $this->renderControl() . $label);

        return Html::tag("div", ["class" => "d-block"], $toggle . $this->help() . $this->error());
    }

    protected function renderControl(): string
    {
        return Html::voidTag("input", [
            "type" => "hidden",
            "name" => $this->name,
            "value" => $this->uncheckedValue,
        ]) . Html::voidTag("input", Html::mergeAttributes([
            "type" => "checkbox",
            "id" => $this->fieldId(),
            "name" => $this->name,
            "value" => $this->value,
            "checked" => $this->isChecked(),
            "class" => Html::classes("form-check-input", $this->fieldClass()),
            ...$this->validationAttributes(),
        ], $this->attributes->all()));
    }

    private function isChecked(): bool
    {
        return in_array(strtolower($this->fieldValue()), ["1", "true", "yes", "on"], true);
    }
}
