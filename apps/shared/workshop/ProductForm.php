<?php

declare(strict_types=1);

namespace Workshop;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\BoundForm;

final class ProductForm extends BoundForm
{
    public string $name;
    public string $description;
    public string $price;

    public function __construct(private readonly Products $products, private readonly ?object $product)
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
        $errors = [];
        if (mb_strlen($this->name) < 2 || mb_strlen($this->name) > 80) {
            $errors["name"][] = "Enter a name between 2 and 80 characters.";
        }
        if ($this->description === "" || mb_strlen($this->description) > 500) {
            $errors["description"][] = "Enter a description up to 500 characters.";
        }
        if (!preg_match('/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/', $this->price)) {
            $errors["price"][] = "Enter a price such as 19.95.";
        }
        if (!$this->validationResult($errors) || !$commit) {
            return null;
        }

        $this->products->save($this, $this->product?->id);
        return ActionResult::saved(
            $this->product === null ? "Product added to the catalogue." : "Product changes saved.",
            "/products",
        );
    }

    public function priceCents(): int
    {
        [$whole, $fraction] = array_pad(explode(".", $this->price, 2), 2, "");
        return (int) $whole * 100 + (int) str_pad($fraction, 2, "0");
    }
}
