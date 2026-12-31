<?php

declare(strict_types=1);

namespace App\Page;

use Atom\Page\PageRoute;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[PageRoute("/products/new", name: "product_new")]
#[PageRoute("/products/{id}/edit", name: "product_edit")]
final class ProductFormPage extends CataloguePage
{
    public readonly string $title;
    public readonly ProductForm $form;

    public function __construct(EntityManagerInterface $db, private readonly ValidatorInterface $validator)
    {
        parent::__construct($db);
    }

    public function template(): string
    {
        return "form.atom.html";
    }

    public function init(): void
    {
        $product = $this->id === null ? null : $this->product();
        $this->title = $product === null ? "Add product" : "Edit product";
        $this->form = new ProductForm($this->db, $product, $this->validator);
    }
}
