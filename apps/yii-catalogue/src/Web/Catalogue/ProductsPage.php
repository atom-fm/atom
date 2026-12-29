<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\Products;
use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Yii3\Page;

final class ProductsPage extends Page
{
    public readonly ProductList $products;

    #[Uri("id")]
    public readonly ?int $productId;

    public function __construct(
        Products $products,
        public readonly ?Product $deleteProduct,
    ) {
        $this->productId = $deleteProduct?->id;
        $this->products = new ProductList($products->all(...));
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        if ($this->deleteProduct === null || $this->deleteProduct->delete() === 0) {
            return ActionResult::saved(location: "/products");
        }
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
