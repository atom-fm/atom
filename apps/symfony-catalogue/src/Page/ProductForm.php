<?php

declare(strict_types=1);

namespace App\Page;

use App\Catalogue\ProductInput;
use App\Entity\Product;
use Atom\Page\PageAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Flash\FlashBagInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ProductForm
{
    public ProductInput $input;
    public array $errors = [];
    public int $status = 200;

    public function __construct(
        private readonly EntityManagerInterface $db,
        private readonly FlashBagInterface $flashes,
        private readonly string $catalogueUrl,
        private readonly ?Product $product,
        private readonly ValidatorInterface $validator,
        private readonly Request $request,
    ) {
        $this->input = $product === null ? new ProductInput() : new ProductInput(
            $product->name, $product->description, number_format($product->price_cents / 100, 2, ".", ""),
        );
    }

    #[PageAction]
    public function submit(bool $commit): ?RedirectResponse
    {
        $input = $this->input = ProductInput::fromBody($this->request->request->all());
        foreach ($this->validator->validate($input) as $violation) {
            $this->errors[$violation->getPropertyPath()][] = $violation->getMessage();
        }
        if ($this->errors !== []) {
            $this->status = 422;
            return null;
        }

        if (!$commit) {
            return null;
        }

        if ($this->product === null) {
            $this->db->persist(new Product($input->name, $input->description, $input->priceCents()));
        } else {
            $this->product->name = $input->name;
            $this->product->description = $input->description;
            $this->product->price_cents = $input->priceCents();
        }
        $this->db->flush();
        $this->flashes->add($this->product === null ? "product-saved" : "product-updated", "Product saved.");
        return new RedirectResponse($this->catalogueUrl, 303);
    }
}
