<?php

declare(strict_types=1);

namespace Atom\Yii3;

abstract class Page
{
    public int $status = 200;

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [];
    }
}
