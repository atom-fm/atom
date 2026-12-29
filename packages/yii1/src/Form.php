<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Page\BoundForm;
use CFormModel;

abstract class Form extends BoundForm
{
    final protected function validate(CFormModel $model): bool
    {
        foreach ($this->fields() as $name) {
            $model->{$name} = $this->{$name};
        }
        $model->validate();
        return $this->validationResult($model->getErrors());
    }
}
