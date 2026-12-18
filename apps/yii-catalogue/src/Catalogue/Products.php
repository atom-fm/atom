<?php

declare(strict_types=1);

namespace App\Catalogue;

final readonly class Products
{
    /** @return list<Product> */
    public function all(): array
    {
        return Product::query()->orderBy(['id' => SORT_DESC])->all();
    }

    public function find(int $id): ?Product
    {
        $product = Product::query()->findByPk($id);

        return $product instanceof Product ? $product : null;
    }

    public function save(string $name, string $description, int $priceCents, ?Product $product = null): void
    {
        $product ??= new Product();
        $product->name = $name;
        $product->description = $description;
        $product->price_cents = $priceCents;
        $product->save();
    }

    public function containsName(string $name): bool
    {
        return Product::query()->where(['name' => $name])->exists();
    }
}
