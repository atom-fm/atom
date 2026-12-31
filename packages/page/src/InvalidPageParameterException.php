<?php

declare(strict_types=1);

namespace Atom\Page;

use InvalidArgumentException;

final class InvalidPageParameterException extends InvalidArgumentException
{
    public function __construct(public readonly string $source, string $name)
    {
        parent::__construct("Invalid {$source} parameter '{$name}'.");
    }
}
