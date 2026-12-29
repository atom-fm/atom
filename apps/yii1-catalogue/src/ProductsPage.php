<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Yii1\Redirect;
use CHttpException;
use Yii;

final class ProductsPage extends CataloguePage
{
    #[Uri("id")]
    public ?int $productId = null;

    public function run(?int $id = null): void
    {
        if ($this->id === "delete") {
            $this->productId = $id ?? throw new CHttpException(400, "Missing product ID.");
        }
        $this->respond("index");
    }

    #[PageAction]
    public function delete(): Redirect
    {
        $id = $this->productId ?? throw new CHttpException(400, "Missing product ID.");
        $this->product($id);
        $products = $this->products();
        unset($products[$id]);
        Yii::app()->session->add("products", $products);
        Yii::app()->user->setFlash("notice", "deleted");
        return new Redirect("/products");
    }

    protected function viewData(): array
    {
        $deleteProduct = $this->productId === null ? null : $this->product($this->productId);
        $notice = Yii::app()->user->getFlash("notice");
        $this->controller->pageTitle = "Product catalogue";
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
