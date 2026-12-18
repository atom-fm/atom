<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class LookupField extends FieldEntry
{
    /** @var list<array{value: string|int, label: string}> */
    public array $options = [];
    public ?string $value = null;
    public string $placeholder = "";
    public bool $disabled = false;

    protected function field(string $content): string
    {
        $label = $this->label === "" ? "" : Html::tag("label", [
            "class" => "form-label",
            "for" => $this->fieldId(),
        ], Html::escape($this->label));

        return Html::tag("div", [], $label . $content);
    }

    protected function renderControl(): string
    {
        return Html::tag("atom-lookup", Html::mergeAttributes([
            "id" => $this->fieldId() . "-lookup",
            "input-id" => $this->fieldId(),
            "input-class" => Html::classes("form-control", $this->fieldClass()),
            "name" => $this->name,
            "value" => $this->value ?? $this->fieldValue(),
            "placeholder" => $this->placeholder,
            "disabled" => $this->disabled,
            "class" => "d-block position-relative",
            "data-options" => json_encode($this->options, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
            ...$this->validationAttributes(),
        ], $this->attributes->all()));
    }
}
