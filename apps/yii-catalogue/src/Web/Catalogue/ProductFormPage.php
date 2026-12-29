<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\ProductInput;
use App\Catalogue\Products;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Yii3\Page;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Session\Flash\FlashInterface;
use Yiisoft\Validator\Validator;

final class ProductFormPage extends Page
{
    #[Uri("id")]
    public readonly ?int $productId;

    public readonly ProductForm $form;

    public function __construct(
        Products $products,
        FlashInterface $flash,
        ResponseInterface $redirect,
        ?Product $product,
        Validator $validator,
        ProductInput $input,
        private readonly string $formUrl,
    ) {
        $this->productId = $product?->id;
        $this->form = new ProductForm($products, $flash, $redirect, $product, $validator, $input);
    }

    #[PageAction]
    public function save(): ?ResponseInterface
    {
        return $this->form->submit(true);
    }

    public function viewData(): array
    {
        if ($this->form->status === 422) {
            $this->status = 422;
        }
        return [
            "title" => $this->productId === null ? "Add product" : "Edit product",
            "formUrl" => $this->formUrl,
            "input" => $this->form->input,
            "errors" => $this->form->errors,
        ];
    }
}
