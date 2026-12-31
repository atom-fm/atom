<?php

declare(strict_types=1);

namespace Catalogue\Pages;

use Atom\Page\ActionResult;
use Atom\Page\PageRoute;
use Catalogue\ProductForm;
use Yii;

#[PageRoute("/products/new", title: "Add product")]
#[PageRoute("/products/{id}/edit", title: "Edit product")]
final class ProductFormPage extends CataloguePage
{
    public readonly string $title;
    public readonly ProductForm $form;

    public function template(): string
    {
        return "form.atom.html";
    }

    public function init(): void
    {
        $product = $this->id === null ? null : $this->product($this->id);
        $this->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($product, function (ProductForm $input): ActionResult {
            $id = $this->id;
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
    }
}
