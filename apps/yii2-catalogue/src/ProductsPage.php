<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\PageAction;
use Atom\Page\Uri;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class ProductsPage extends CataloguePage
{
    #[Uri("id")]
    public ?int $productId = null;

    public function run(?int $id = null): string|Response
    {
        if ($this->id === "delete") {
            $this->productId = $id ?? throw new BadRequestHttpException();
        }
        return $this->respond("index");
    }

    #[PageAction]
    public function delete(): Response
    {
        $id = $this->productId ?? throw new BadRequestHttpException();
        $this->product($id);
        $products = $this->products();
        unset($products[$id]);
        Yii::$app->session->set("products", $products);
        Yii::$app->session->setFlash("notice", "deleted");
        return $this->controller->redirect("/products", 303);
    }

    protected function viewData(): array
    {
        $deleteProduct = $this->productId === null ? null : $this->product($this->productId);
        $notice = Yii::$app->session->getFlash("notice");
        $this->controller->view->title = "Product catalogue";
        return [
            "products" => $this->products(),
            "saved" => $notice === "saved",
            "updated" => $notice === "updated",
            "deleted" => $notice === "deleted",
            "deleteProduct" => $deleteProduct,
            "deleteUrl" => $deleteProduct ? "/products/{$deleteProduct->id}/delete" : "",
        ];
    }
}
