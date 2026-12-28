<?php

declare(strict_types=1);

namespace App\Errors;

use Atom\Modules\ErrorPages\StatusPage;

final class DefaultErrorPage extends StatusPage
{
    public ?string $layout = ErrorLayout::class;
}
