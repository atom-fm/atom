<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Html;

final class RangeSlider extends FieldEntry
{
    public ?float $value = null;
    public float $min = 0;
    public float $max = 100;
    public float $step = 1;

    protected function renderControl(): string
    {
        $value = $this->value ?? $this->fieldValue();

        return Html::voidTag("input", Html::mergeAttributes([
            "type" => "range",
            "class" => Html::classes("form-range", $this->fieldClass()),
            "id" => $this->fieldId(),
            "name" => $this->name,
            "min" => $this->min,
            "max" => $this->max,
            "step" => $this->step > 0 ? $this->step : 1,
            "value" => is_numeric($value) ? $value : null,
            ...$this->validationAttributes(),
        ], $this->attributes->all()));
    }
}
