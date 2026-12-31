<?php

declare(strict_types=1);

namespace Catalogue\Pages;

use Atom\Page\FromRoute;
use Atom\Yii2\RoutedPage;
use Workshop\Catalogue\SampleProducts;
use Yii;
use yii\web\NotFoundHttpException;

abstract class CataloguePage extends RoutedPage
{
    #[FromRoute]
    public ?int $id = null;

    /** @return array<int, object> */
    protected function products(): array
    {
        $products = Yii::$app->session->get("products");
        if ($products === null) {
            $products = [];
            foreach (SampleProducts::ITEMS as $index => [$name, $description, $price]) {
                $id = $index + 1;
                $products[$id] = (object) [
                    "id" => $id, "name" => $name, "description" => $description, "price_cents" => $price,
                ];
            }
        }
        return $products;
    }

    protected function product(int $id): object
    {
        return $this->products()[$id] ?? throw new NotFoundHttpException("Product not found.");
    }
}
