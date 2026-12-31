<?php

declare(strict_types=1);

namespace App\Page;

use App\Entity\Product;
use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Workshop\Catalogue\BrowsesProducts;

#[PageRoute("/", name: "home")]
#[PageRoute("/products", name: "products")]
#[PageRoute("/products/{id}/delete", name: "product_delete")]
final class ProductsPage extends CataloguePage
{
    use BrowsesProducts;

    public readonly ?Product $deleteProduct;

    public function init(): void
    {
        $this->deleteProduct = $this->id === null ? null : $this->product();
        $this->loadProducts($this->db->getRepository(Product::class)->findAll());
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $this->db->remove($this->deleteProduct ?? throw new NotFoundHttpException("Product not found."));
        $this->db->flush();
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
