<?php

declare(strict_types=1);

namespace Atom\Components;

use InvalidArgumentException;

/** Request-local field supplied by the framework that validates the submission. */
final readonly class FormCsrf
{
    public function __construct(public string $name, public string $token)
    {
        if ($name === "" || $token === "") {
            throw new InvalidArgumentException("A CSRF field requires a name and a token.");
        }
    }
}
