<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Product;
use App\Page\ProductFormPage;
use App\Page\ProductsPage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class CatalogueController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $db,
        private readonly ValidatorInterface $validator,
    ) {}

    #[Route("/", name: "home", methods: ["GET"])]
    #[Route("/products", name: "products", methods: ["GET"])]
    #[Route("/products/{id<\d+>}/delete", name: "product_delete", methods: ["GET", "POST"])]
    public function index(?int $id = null): ProductsPage
    {
        return new ProductsPage(
            $this->db,
            $id === null ? null : $this->product($id),
        );
    }

    #[Route("/products/new", name: "product_new", methods: ["GET", "POST"])]
    #[Route("/products/{id<\d+>}/edit", name: "product_edit", methods: ["GET", "POST"])]
    public function form(?int $id = null): ProductFormPage
    {
        return new ProductFormPage(
            $this->db,
            $id === null ? null : $this->product($id),
            $this->validator,
        );
    }

    private function product(int $id): Product
    {
        return $this->db->find(Product::class, $id) ?? throw $this->createNotFoundException("Product not found.");
    }
}
