<?php

declare(strict_types=1);

namespace Atom\Components;

final class FieldErrors
{
    /** @return object|null An error bag with the methods described by FieldErrorBag. */
    public static function from(mixed $source): ?object
    {
        if (!is_object($source) || !StructuralType::matches($source, FieldErrorsProvider::class)) {
            return null;
        }

        $errors = $source->errors();
        return is_object($errors) && StructuralType::matches($errors, FieldErrorBag::class) ? $errors : null;
    }
}
