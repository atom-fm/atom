<?php

declare(strict_types=1);

namespace Catalogue\Pages;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Workshop\Catalogue\BrowsesProducts;
use Yii;
use yii\web\BadRequestHttpException;

#[PageRoute("/", title: "Product catalogue")]
#[PageRoute("/products", title: "Product catalogue")]
#[PageRoute("/products/{id}/delete", title: "Product catalogue")]
final class ProductsPage extends CataloguePage
{
    use BrowsesProducts;

    public readonly ?object $deleteProduct;

    public function init(): void
    {
        $this->deleteProduct = $this->id === null ? null : $this->product($this->id);
        $this->loadProducts($this->products());
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $id = $this->id ?? throw new BadRequestHttpException();
        $products = $this->products();
        unset($products[$id]);
        Yii::$app->session->set("products", $products);
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
