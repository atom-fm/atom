<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class TextAreaField extends FieldEntry
{
    public ?string $value = null;
    public bool $inferMaxLength = false;
    public bool $counter = false;

    public function render(): string
    {
        $field = parent::render();
        if (!$this->counter) {
            return $field;
        }

        $count = Html::tag("span", [
            "id" => $this->fieldId() . "-count",
            "class" => "form-hint d-block text-end",
            "data-atom-character-count" => true,
        ]);
        return Html::tag("atom-textarea-counter", ["class" => "d-block"], $field . $count);
    }

    protected function renderControl(): string
    {
        return Html::tag("textarea", Html::mergeAttributes([
            "id" => $this->fieldId(),
            "name" => $this->name,
            "class" => Html::classes("form-control", $this->fieldClass()),
            ...$this->validationAttributes($this->counter ? $this->fieldId() . "-count" : null),
            "maxlength" => $this->inferMaxLength ? $this->inferredMaxLength() : null,
        ], $this->attributes->all()), Html::escape($this->fieldValue()));
    }

    protected function fieldValue(): string
    {
        if ($this->value !== null) {
            return $this->value;
        }

        return parent::fieldValue();
    }
}
