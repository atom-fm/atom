<?php

declare(strict_types=1);

namespace Atom\Tests\Module\Fixtures\Errors;

use Atom\Modules\ErrorPages\StatusPage;

final class FallbackPage extends StatusPage
{
    public ?string $layout = ErrorLayout::class;
}
