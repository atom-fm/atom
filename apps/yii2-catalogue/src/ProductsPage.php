<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class ProductsPage extends CataloguePage
{
    public readonly ProductList $products;

    #[Uri("id")]
    public ?int $productId = null;

    public readonly ?object $deleteProduct;

    public function run(?int $id = null): string|Response
    {
        if ($this->id === "delete") {
            $this->productId = $id ?? throw new BadRequestHttpException();
        }
        $this->deleteProduct = $this->productId === null ? null : $this->product($this->productId);
        $this->products = new ProductList($this->products(...));
        $this->controller->view->title = "Product catalogue";
        return $this->respond("index");
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $id = $this->productId ?? throw new BadRequestHttpException();
        $products = $this->products();
        unset($products[$id]);
        Yii::$app->session->set("products", $products);
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
