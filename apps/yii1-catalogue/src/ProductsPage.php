<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Yii;
use CHttpException;

final class ProductsPage extends CataloguePage
{
    public readonly ProductList $products;

    #[Uri("id")]
    public ?int $productId = null;

    public readonly ?object $deleteProduct;

    public function run(?int $id = null): void
    {
        if ($this->id === "delete") {
            $this->productId = $id ?? throw new CHttpException(400, "Missing product ID.");
        }
        $this->deleteProduct = $this->productId === null ? null : $this->product($this->productId);
        $this->products = new ProductList($this->products(...));
        $this->controller->pageTitle = "Product catalogue";
        $this->respond("index");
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
