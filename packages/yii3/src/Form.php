<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Page\BoundForm;
use Yiisoft\Validator\ValidatorInterface;

abstract class Form extends BoundForm
{
    final protected function validate(ValidatorInterface $validator): bool
    {
        return $this->validationResult($validator->validate($this)->getErrorMessagesIndexedByProperty());
    }
}
