<?php

declare(strict_types=1);

namespace App\Page;

use App\Entity\Product;
use Atom\Page\Uri;
use Atom\Symfony\Page;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductFormPage extends Page
{
    public const string TEMPLATE = "form";

    #[Uri("id")]
    public readonly ?int $productId;

    public readonly string $title;
    public readonly ProductForm $form;

    public function __construct(
        EntityManagerInterface $db,
        ?Product $product,
        ValidatorInterface $validator,
    ) {
        $this->productId = $product?->id;
        $this->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($db, $product, $validator);
    }
}
