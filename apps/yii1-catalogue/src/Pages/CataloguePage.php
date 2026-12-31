<?php

declare(strict_types=1);

namespace Catalogue\Pages;

use Atom\Page\FromRoute;
use Atom\Yii1\RoutedPage;
use Workshop\Catalogue\SampleProducts;
use CHttpException;
use Yii;

abstract class CataloguePage extends RoutedPage
{
    #[FromRoute("id")]
    public ?int $productId = null;

    /** @return array<int, object> */
    protected function products(): array
    {
        $products = Yii::app()->session->get("products");
        if ($products !== null) {
            return $products;
        }
        $products = [];
        foreach (SampleProducts::ITEMS as $index => [$name, $description, $price]) {
            $id = $index + 1;
            $products[$id] = (object) [
                "id" => $id, "name" => $name, "description" => $description, "price_cents" => $price,
            ];
        }
        return $products;
    }

    protected function product(int $id): object
    {
        return $this->products()[$id] ?? throw new CHttpException(404, "Product not found.");
    }
}
