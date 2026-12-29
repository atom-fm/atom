<?php

declare(strict_types=1);

namespace Atom\Symfony;

abstract class Page
{
    public const ?string TEMPLATE = null;
    public int $status = 200;

    /** @return array<string, mixed> */
    public function viewData(): array
    {
        return [];
    }
}
