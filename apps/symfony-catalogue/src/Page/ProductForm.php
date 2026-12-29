<?php

declare(strict_types=1);

namespace App\Page;

use App\Catalogue\ProductInput;
use App\Entity\Product;
use Atom\Page\ActionResult;
use Atom\Page\PageAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductForm extends ProductInput
{
    public function __construct(
        private readonly EntityManagerInterface $db,
        private readonly ?Product $product,
        private readonly ValidatorInterface $validator,
    ) {
        parent::__construct(
            $product->name ?? "",
            $product->description ?? "",
            $product ? number_format($product->price_cents / 100, 2, ".", "") : "",
        );
    }

    #[PageAction]
    public function submit(bool $commit): ?ActionResult
    {
        if (!$this->validate($this->validator) || !$commit) {
            return null;
        }

        if ($this->product === null) {
            $this->db->persist(new Product($this->name, $this->description, $this->priceCents()));
        } else {
            $this->product->name = $this->name;
            $this->product->description = $this->description;
            $this->product->price_cents = $this->priceCents();
        }
        $this->db->flush();
        return ActionResult::saved(
            $this->product === null ? "Product added to the catalogue." : "Product changes saved.",
            "/products",
        );
    }
}
