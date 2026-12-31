<?php

declare(strict_types=1);

namespace Catalogue\Pages;

use Atom\Page\ActionResult;
use Atom\Page\PageRoute;
use Yii;
use Catalogue\ProductForm;

#[PageRoute("/products/new", name: "products.create")]
#[PageRoute("/products/{id}/edit", name: "products.edit")]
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
        $product = $this->productId === null ? null : $this->product($this->productId);
        $this->title = Yii::app()->controller->pageTitle = $product === null ? "Add product" : "Edit product";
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
            Yii::app()->session->add("products", $products);
            return ActionResult::saved(
                $id === null ? "Product added to the catalogue." : "Product changes saved.",
                "/products",
            );
        });
    }
}
