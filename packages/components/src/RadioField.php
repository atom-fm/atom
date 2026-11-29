<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class RadioField extends FieldEntry
{
    /** @var iterable<mixed> */
    public iterable $options = [];
    public string $optionValue = "value";
    public string $optionText = "text";
    public ?string $value = null;
    public string $orientation = "vertical";

    public function render(): string
    {
        $legend = $this->label === ""
            ? ""
            : Html::tag("legend", ["class" => "form-label"], Html::escape($this->label));

        $content = $legend;
        $content .= Html::tag("div", [
            "class" => "atom-radio-field__options",
            "data-orientation" => $this->orientation,
        ], $this->optionsHtml());
        $content .= $this->help() . $this->error();

        return Html::tag("fieldset", [
            "class" => "d-block",
            "aria-describedby" => $this->describedBy(),
        ], $content);
    }

    protected function renderControl(): string
    {
        return $this->optionsHtml();
    }

    private function optionsHtml(): string
    {
        $html = "";
        $selected = $this->fieldValue();
        $index = 0;

        foreach ($this->options as $key => $option) {
            $value = FieldOption::part($option, $this->optionValue, $key);
            $text = FieldOption::part($option, $this->optionText, $value);
            $id = $this->fieldId() . "-" . $index++;

            $input = Html::voidTag("input", Html::mergeAttributes([
                "type" => "radio",
                "id" => $id,
                "name" => $this->name,
                "value" => $value,
                "checked" => (string) $value === $selected,
                "class" => Html::classes("form-check-input", $this->fieldClass()),
                ...$this->validationAttributes(),
            ], $this->attributes->all()));

            $html .= Html::tag("label", [
                "class" => "form-check",
                "for" => $id,
            ], $input . Html::tag("span", ["class" => "form-check-label"], Html::escape($text)));
        }

        return $html;
    }

    protected function fieldValue(): string
    {
        return $this->value ?? parent::fieldValue();
    }
}
