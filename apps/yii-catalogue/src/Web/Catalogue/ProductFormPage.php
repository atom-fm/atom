<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\Products;
use Atom\Page\Uri;
use Atom\Yii3\Page;
use Yiisoft\Validator\Validator;

final class ProductFormPage extends Page
{
    #[Uri("id")]
    public readonly ?int $productId;

    public readonly string $title;
    public readonly ProductForm $form;

    public function __construct(
        Products $products,
        ?Product $product,
        Validator $validator,
    ) {
        $this->productId = $product?->id;
        $this->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($products, $product, $validator);
    }
}
