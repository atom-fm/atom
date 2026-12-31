<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\PageFlash;

abstract class ControllerPage
{
    use PageFlash;

    public const ?string TEMPLATE = null;
    public int $status = 200;

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [];
    }
}
