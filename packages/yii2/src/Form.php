<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Page\BoundForm;
use yii\base\DynamicModel;

abstract class Form extends BoundForm
{
    /** @param array<int, array<mixed>> $rules */
    final protected function validate(array $rules): bool
    {
        $values = [];
        foreach ($this->fields() as $name) {
            $values[$name] = $this->{$name};
        }
        return $this->validationResult(DynamicModel::validateData($values, $rules)->getErrors());
    }
}
