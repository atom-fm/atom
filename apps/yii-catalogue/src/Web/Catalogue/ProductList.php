<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use Closure;

final class ProductList
{
    /** @var array<int, object>|null */
    private ?array $items = null;

    /** @param Closure(): array<int, object> $load */
    public function __construct(private readonly Closure $load) {}

    /** @return array<int, object> */
    public function all(): array
    {
        return $this->items ??= ($this->load)();
    }
}
