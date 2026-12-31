<?php

declare(strict_types=1);

namespace App\Web\Catalogue;

use App\Catalogue\Product;
use App\Catalogue\Products;
use Atom\Page\FromRoute;
use Atom\Yii3\Page;

abstract class CataloguePage extends Page
{
    #[FromRoute]
    public ?int $id = null;

    public function __construct(protected readonly Products $store) {}

    protected function product(): Product
    {
        return $this->store->find($this->id) ?? $this->notFound("Product not found.");
    }
}
