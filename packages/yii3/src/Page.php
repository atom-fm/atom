<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Page\PageFlash;

abstract class Page
{
    use PageFlash;

    public int $status = 200;

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [];
    }
}
