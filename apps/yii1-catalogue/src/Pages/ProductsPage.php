<?php

declare(strict_types=1);

namespace Catalogue\Pages;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Yii;
use CHttpException;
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
        $this->deleteProduct = $this->productId === null ? null : $this->product($this->productId);
        $this->loadProducts($this->products());
        Yii::app()->controller->pageTitle = "Product catalogue";
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $id = $this->productId ?? throw new CHttpException(400, "Missing product ID.");
        $products = $this->products();
        unset($products[$id]);
        Yii::app()->session->add("products", $products);
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
