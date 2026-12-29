<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Page\PageAction;
use Atom\Page\Uri;
use Yii;
use yii\base\DynamicModel;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class ProductFormPage extends CataloguePage
{
    #[Uri("id")]
    public ?int $productId = null;

    public readonly ProductForm $form;

    public function run(?int $id = null): string|Response
    {
        if ($this->id === "edit") {
            $this->productId = $id ?? throw new BadRequestHttpException();
        }
        $product = $this->productId === null ? null : $this->product($this->productId);
        $input = new DynamicModel([
            "name" => $product->name ?? "",
            "description" => $product->description ?? "",
            "price" => $product ? number_format($product->price_cents / 100, 2, ".", "") : "",
        ]);
        $input->addRule(["name", "description", "price"], "trim")
            ->addRule(["name", "description", "price"], "required")
            ->addRule("name", "string", ["max" => 80])
            ->addRule("description", "string", ["max" => 500])
            ->addRule("price", "match", ["pattern" => '/^\d{1,8}(?:\.\d{1,2})?$/D']);

        $this->form = new ProductForm($input, function () use ($input): Response {
            $id = $this->productId;
            $products = $this->products();
            $key = $id ?? (max(array_keys($products ?: [0])) + 1);
            $products[$key] = (object) [
                "id" => $key,
                "name" => $input->name,
                "description" => $input->description,
                "price_cents" => (int) round((float) $input->price * 100),
            ];
            Yii::$app->session->set("products", $products);
            Yii::$app->session->setFlash("notice", $id === null ? "saved" : "updated");
            return $this->controller->redirect("/products", 303);
        });
        return $this->respond("form");
    }

    #[PageAction]
    public function save(): ?Response
    {
        return $this->form->submit(true);
    }

    protected function viewData(): array
    {
        $id = $this->productId;
        $title = $id === null ? "Add product" : "Edit product";
        $this->controller->view->title = $title;
        return [
            "title" => $title,
            "input" => $this->form->input,
            "errors" => $this->form->input->errors,
            "formUrl" => $id === null ? "/products/new" : "/products/{$id}/edit",
        ];
    }
}
