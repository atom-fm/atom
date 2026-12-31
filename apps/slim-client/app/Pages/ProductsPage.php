<?php

declare(strict_types=1);

namespace App\Pages;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Workshop\Catalogue\BrowsesProducts;

#[PageRoute("/", name: "home")]
#[PageRoute("/products", name: "products")]
#[PageRoute("/products/{id}/delete", name: "products.delete")]
final class ProductsPage extends CataloguePage
{
    use BrowsesProducts;

    public readonly ?object $deleteProduct;

    public function init(): void
    {
        $this->deleteProduct = $this->id === null ? null : $this->product();
        $this->loadProducts($this->store->all());
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $this->store->delete($this->deleteProduct?->id ?? $this->notFound());
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
