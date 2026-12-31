<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Workshop\Catalogue\BrowsesProducts;

#[PageRoute("/", name: "home")]
#[PageRoute("/products", name: "products")]
#[PageRoute("/products/{id}/delete", name: "products.confirm-delete")]
final class ProductsPage extends CataloguePage
{
    use BrowsesProducts;

    public readonly ?Product $deleteProduct;

    public function init(): void
    {
        $this->deleteProduct = $this->id === null ? null : $this->product();
        $this->loadProducts($this->store->all());
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        if ($this->deleteProduct === null || $this->deleteProduct->delete() === 0) {
            $this->notFound("Product not found.");
        }
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
