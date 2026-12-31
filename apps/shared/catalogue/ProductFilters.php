<?php

declare(strict_types=1);

namespace Workshop\Catalogue;

use Atom\Page\BoundForm;

final class ProductFilters extends BoundForm
{
    public const SORTS = [
        "newest" => "Newest first",
        "name" => "Name (A to Z)",
        "price" => "Price (low to high)",
        "price-desc" => "Price (high to low)",
    ];

    public string $search = "";
    public string $sort = "newest";

    protected function fields(): array
    {
        return ["search", "sort"];
    }
}
