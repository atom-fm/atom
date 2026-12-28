<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages;

use Atom\Page\Page;

abstract class StatusPage extends Page
{
    final public function __construct(
        public readonly int $status,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $errorId
    ) {}
}
