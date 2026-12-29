<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\ActionResult;
use Atom\Page\Uri;
use Yii;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class ProductFormPage extends CataloguePage
{
    #[Uri("id")]
    public ?int $productId = null;

    public readonly string $title;
    public readonly ProductForm $form;

    public function run(?int $id = null): string|Response
    {
        if ($this->id === "edit") {
            $this->productId = $id ?? throw new BadRequestHttpException();
        }
        $product = $this->productId === null ? null : $this->product($this->productId);
        $this->title = $this->controller->view->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($product, function (ProductForm $input): ActionResult {
            $id = $this->productId;
            $products = $this->products();
            $key = $id ?? (max(array_keys($products ?: [0])) + 1);
            $products[$key] = (object) [
                "id" => $key,
                "name" => $input->name,
                "description" => $input->description,
                "price_cents" => $input->priceCents(),
            ];
            Yii::$app->session->set("products", $products);
            return ActionResult::saved(
                $id === null ? "Product added to the catalogue." : "Product changes saved.",
                "/products",
            );
        });
        return $this->respond("form");
    }
}
