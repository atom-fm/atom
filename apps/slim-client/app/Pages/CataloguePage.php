<?php

declare(strict_types=1);

namespace App\Pages;

use Atom\Slim\RoutedPage;
use Atom\Page\FromRoute;
use Workshop\Products;

abstract class CataloguePage extends RoutedPage
{
    #[FromRoute]
    public ?int $id = null;

    public function __construct(protected readonly Products $store) {}

    protected function product(): object
    {
        return $this->store->find($this->id) ?? $this->notFound();
    }
}
