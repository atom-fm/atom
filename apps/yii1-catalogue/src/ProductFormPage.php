<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Yii1\Redirect;
use CHttpException;
use Yii;

final class ProductFormPage extends CataloguePage
{
    #[Uri("id")]
    public ?int $productId = null;

    public readonly ProductForm $form;

    public function run(?int $id = null): void
    {
        if ($this->id === "edit") {
            $this->productId = $id ?? throw new CHttpException(400, "Missing product ID.");
        }
        $product = $this->productId === null ? null : $this->product($this->productId);
        $input = new ProductInput();
        $input->attributes = [
            "name" => $product->name ?? "",
            "description" => $product->description ?? "",
            "price" => $product ? number_format($product->price_cents / 100, 2, ".", "") : "",
        ];

        $this->form = new ProductForm($input, function () use ($input): Redirect {
            $id = $this->productId;
            $products = $this->products();
            $key = $id ?? (max(array_keys($products ?: [0])) + 1);
            $products[$key] = (object) [
                "id" => $key,
                "name" => $input->name,
                "description" => $input->description,
                "price_cents" => (int) round((float) $input->price * 100),
            ];
            Yii::app()->session->add("products", $products);
            Yii::app()->user->setFlash("notice", $id === null ? "saved" : "updated");
            return new Redirect("/products");
        });
        $this->respond("form");
    }

    #[PageAction]
    public function save(): ?Redirect
    {
        return $this->form->submit(true);
    }

    protected function viewData(): array
    {
        $id = $this->productId;
        $title = $id === null ? "Add product" : "Edit product";
        $this->controller->pageTitle = $title;
        return [
            "title" => $title,
            "input" => $this->form->input,
            "errors" => $this->form->input->errors,
            "formUrl" => $id === null ? "/products/new" : "/products/{$id}/edit",
        ];
    }
}
