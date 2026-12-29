<?php

declare(strict_types=1);

namespace App\Page;

use App\Entity\Product;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Symfony\Page;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class ProductsPage extends Page
{
    public const string TEMPLATE = "index";

    #[Uri("id")]
    public readonly ?int $productId;

    public function __construct(
        private readonly EntityManagerInterface $db,
        private readonly FlashBagInterface $flashes,
        private readonly string $catalogueUrl,
        private readonly ?Product $product,
        private readonly string $deleteUrl,
    ) {
        $this->productId = $product?->id;
    }

    #[PageAction]
    public function delete(): RedirectResponse
    {
        $this->db->remove($this->product ?? throw new NotFoundHttpException("Product not found."));
        $this->db->flush();
        $this->flashes->add("product-deleted", "Product deleted from the catalogue.");
        return new RedirectResponse($this->catalogueUrl, 303);
    }

    public function viewData(): array
    {
        return [
            "products" => $this->db->getRepository(Product::class)->findBy([], ["id" => "DESC"]),
            "saved" => $this->flashes->get("product-saved") !== [],
            "updated" => $this->flashes->get("product-updated") !== [],
            "deleted" => $this->flashes->get("product-deleted") !== [],
            "deleteProduct" => $this->product,
            "deleteUrl" => $this->deleteUrl,
        ];
    }
}
