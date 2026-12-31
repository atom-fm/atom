<?php

declare(strict_types=1);

namespace Workshop\Catalogue;

final readonly class ProductList
{
    private const SIZE = 6;

    public int $count;
    public int $pages;
    public int $page;
    private array $items;

    /** @param array<int, object> $products */
    public function __construct(array $products, string $search, string $sort, int $page)
    {
        if ($search !== "") {
            $products = array_filter($products, static fn(object $product) =>
                mb_stripos($product->name . " " . $product->description, $search) !== false);
        }
        usort($products, static fn(object $a, object $b) => (match ($sort) {
            "name" => strcasecmp($a->name, $b->name),
            "price" => $a->price_cents <=> $b->price_cents,
            "price-desc" => $b->price_cents <=> $a->price_cents,
            default => 0,
        }) ?: $b->id <=> $a->id);
        $this->count = count($products);
        $this->pages = max(1, (int) ceil($this->count / self::SIZE));
        $this->page = max(1, min($page, $this->pages));
        $this->items = array_slice($products, ($this->page - 1) * self::SIZE, self::SIZE);
    }

    /** @return list<object> */
    public function all(): array
    {
        return $this->items;
    }
}
