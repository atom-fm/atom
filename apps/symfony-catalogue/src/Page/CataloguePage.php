<?php

declare(strict_types=1);

namespace App\Page;

use App\Entity\Product;
use Atom\Page\FromRoute;
use Atom\Symfony\RoutedPage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

abstract class CataloguePage extends RoutedPage
{
    #[FromRoute]
    public ?int $id = null;

    public function __construct(protected readonly EntityManagerInterface $db) {}

    protected function product(): Product
    {
        return $this->db->find(Product::class, $this->id) ?? throw new NotFoundHttpException("Product not found.");
    }
}
