<?php

declare(strict_types=1);

namespace App\Page;

use App\Entity\Product;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Atom\Symfony\Page;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductFormPage extends Page
{
    public const string TEMPLATE = "form";

    #[Uri("id")]
    public readonly ?int $productId;

    public readonly ProductForm $form;

    public function __construct(
        EntityManagerInterface $db,
        FlashBagInterface $flashes,
        string $catalogueUrl,
        ?Product $product,
        private readonly string $formUrl,
        ValidatorInterface $validator,
        Request $request,
    ) {
        $this->productId = $product?->id;
        $this->form = new ProductForm($db, $flashes, $catalogueUrl, $product, $validator, $request);
    }

    #[PageAction]
    public function save(): ?RedirectResponse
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
