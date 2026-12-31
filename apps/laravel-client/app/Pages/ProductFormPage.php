<?php

declare(strict_types=1);

namespace App\Pages;

use Atom\Page\PageRoute;
use Workshop\ProductForm;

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
        $product = $this->id === null ? null : $this->product();
        $this->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($this->store, $product);
    }
}
