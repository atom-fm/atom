<?php

declare(strict_types=1);

namespace App\Page;

use App\Entity\Product;
use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Symfony\Page;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ProductsPage extends Page
{
    public const string TEMPLATE = "index";

    public readonly ProductList $products;

    #[Uri("id")]
    public readonly ?int $productId;

    public function __construct(
        private readonly EntityManagerInterface $db,
        public readonly ?Product $deleteProduct,
    ) {
        $this->productId = $deleteProduct?->id;
        $this->products = new ProductList(fn() => $db->getRepository(Product::class)->findBy([], ["id" => "DESC"]));
    }

    #[PageAction]
    public function delete(): ActionResult
    {
        $this->db->remove($this->deleteProduct ?? throw new NotFoundHttpException("Product not found."));
        $this->db->flush();
        return ActionResult::saved("Product deleted from the catalogue.", "/products");
    }
}
