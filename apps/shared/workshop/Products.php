<?php

declare(strict_types=1);

namespace Workshop;

use Closure;
use Workshop\Catalogue\SampleProducts;

final class Products
{
    /**
     * @param array<int, object>|null $items
     * @param Closure(array<int, object>): void $persist
     */
    public function __construct(private ?array $items, private readonly Closure $persist)
    {
        if ($this->items === null) {
            $this->items = [];
            foreach (SampleProducts::ITEMS as $index => [$name, $description, $price]) {
                $id = $index + 1;
                $this->items[$id] = (object) [
                    "id" => $id, "name" => $name, "description" => $description, "price_cents" => $price,
                ];
            }
        }
    }

    /** @return array<int, object> */
    public function all(): array
    {
        return $this->items;
    }

    public function find(int $id): ?object
    {
        return $this->items[$id] ?? null;
    }

    public function save(ProductForm $input, ?int $id): void
    {
        $id ??= max(array_keys($this->items ?: [0])) + 1;
        $this->items[$id] = (object) [
            "id" => $id,
            "name" => $input->name,
            "description" => $input->description,
            "price_cents" => $input->priceCents(),
        ];
        ($this->persist)($this->items);
    }

    public function delete(int $id): void
    {
        unset($this->items[$id]);
        ($this->persist)($this->items);
    }
}
