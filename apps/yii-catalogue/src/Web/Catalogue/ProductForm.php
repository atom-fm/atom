<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\ProductInput;
use App\Catalogue\Products;
use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Yiisoft\Validator\Validator;

final class ProductForm extends ProductInput
{
    public function __construct(
        private readonly Products $products,
        private readonly ?Product $product,
        private readonly Validator $validator,
    ) {
        parent::__construct(
            $product->name ?? "",
            $product->description ?? "",
            $product ? number_format($product->price_cents / 100, 2, ".", "") : "",
        );
    }

    #[PageAction]
    public function submit(bool $commit): ?ActionResult
    {
        if (!$this->validate($this->validator) || !$commit) {
            return null;
        }

        $this->products->save($this->name, $this->description, $this->priceCents(), $this->product);
        return ActionResult::saved(
            $this->product === null ? "Product added to the catalogue." : "Product changes saved.",
            "/products",
        );
    }
}
