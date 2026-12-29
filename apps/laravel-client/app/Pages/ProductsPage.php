<?php

declare(strict_types=1);

namespace App\Pages;

use Atom\Laravel\Page;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Workshop\Products;

final class ProductsPage extends Page
{
    public const string TEMPLATE = "catalogue::index";

    #[Uri("id")]
    public readonly ?int $productId;

    public function __construct(
        public readonly Products $products,
        public readonly ?object $deleteProduct = null,
    ) {
        $this->productId = $deleteProduct?->id;
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $this->products->delete($this->productId ?? throw new InvalidPageActionInputException("Missing product."));
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
