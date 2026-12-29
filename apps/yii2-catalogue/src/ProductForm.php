<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Yii2\Form;

final class ProductForm extends Form
{
    public string $name;
    public string $description;
    public string $price;

    public function __construct(?object $product, private readonly \Closure $save)
    {
        $this->name = $product->name ?? "";
        $this->description = $product->description ?? "";
        $this->price = $product ? number_format($product->price_cents / 100, 2, ".", "") : "";
    }

    protected function fields(): array
    {
        return ["name", "description", "price"];
    }

    #[PageAction]
    public function submit(bool $commit): ?ActionResult
    {
        $valid = $this->validate([
            [$this->fields(), "required"],
            ["name", "string", "min" => 2, "max" => 80],
            ["description", "string", "max" => 500],
            ["price", "match", "pattern" => '/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/'],
        ]);
        return $valid && $commit ? ($this->save)($this) : null;
    }

    public function priceCents(): int
    {
        [$whole, $fraction] = array_pad(explode(".", $this->price, 2), 2, "");
        return (int) $whole * 100 + (int) str_pad($fraction, 2, "0");
    }
}
