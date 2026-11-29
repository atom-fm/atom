<?php

declare(strict_types=1);

namespace Atom\Components;

use Atom\View\Component\ComponentInterface;
use Atom\View\Html;

final class TextArea implements ComponentInterface
{
    use FieldComponent;

    public function render(): string
    {
        return Html::tag("textarea", Html::mergeAttributes([
            "id" => $this->fieldId(),
            "name" => $this->name,
            "class" => Html::classes("form-control", $this->fieldClass()),
            ...$this->validationAttributes(),
        ], $this->extraAttributes()), Html::escape($this->fieldValue()));
    }
}
