<?php

declare(strict_types=1);

namespace Atom\Authorization;

use Atom\Http\HttpException;
use Atom\Http\HttpStatus;

final class AuthorizationException extends HttpException
{
    public function __construct()
    {
        parent::__construct(HttpStatus::Forbidden->value, "Permission denied.");
    }
}
