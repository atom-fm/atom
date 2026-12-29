<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\BoundForm;
use Symfony\Component\Validator\Validator\ValidatorInterface;

abstract class Form extends BoundForm
{
    final protected function validate(ValidatorInterface $validator): bool
    {
        $messages = [];
        foreach ($validator->validate($this) as $violation) {
            $messages[$violation->getPropertyPath()][] = (string) $violation->getMessage();
        }
        return $this->validationResult($messages);
    }
}
