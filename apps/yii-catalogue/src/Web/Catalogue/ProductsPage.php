<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\Products;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Yii3\Page;
use Psr\Http\Message\ResponseInterface;
use Yiisoft\Session\Flash\FlashInterface;

final class ProductsPage extends Page
{
    #[Uri("id")]
    public readonly ?int $productId;

    public function __construct(
        private readonly Products $products,
        private readonly FlashInterface $flash,
        private readonly ResponseInterface $redirect,
        private readonly ?Product $product,
        private readonly string $deleteUrl,
    ) {
        $this->productId = $product?->id;
    }

    #[PageAction]
    public function delete(): ResponseInterface
    {
        if ($this->product !== null && $this->product->delete() > 0) {
            $this->flash->set("product-deleted");
        }

        return $this->redirect;
    }

    public function viewData(): array
    {
        return [
            "products" => $this->products->all(),
            "saved" => $this->flash->get("product-saved") === true,
            "updated" => $this->flash->get("product-updated") === true,
            "deleted" => $this->flash->get("product-deleted") === true,
            "deleteProduct" => $this->product,
            "deleteUrl" => $this->deleteUrl,
        ];
    }
}
