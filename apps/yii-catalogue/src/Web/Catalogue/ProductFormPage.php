<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Products;
use Atom\Page\PageRoute;
use Yiisoft\Validator\Validator;

#[PageRoute("/products/new", name: "products.create")]
#[PageRoute("/products/{id}/edit", name: "products.edit")]
final class ProductFormPage extends CataloguePage
{
    public readonly string $title;
    public readonly ProductForm $form;

    public function __construct(Products $store, private readonly Validator $validator)
    {
        parent::__construct($store);
    }

    public function template(): string
    {
        return "form.atom.html";
    }

    public function init(): void
    {
        $product = $this->id === null ? null : $this->product();
        $this->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($this->store, $product, $this->validator);
    }
}
