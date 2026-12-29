<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Yii1\Page;
use CHttpException;
use Yii;

abstract class CataloguePage extends Page
{
    /** @return array<int, object> */
    protected function products(): array
    {
        return Yii::app()->session->get("products", [
            1 => (object) ["id" => 1, "name" => "Steel ruler", "description" => "30 cm workshop ruler", "price_cents" => 895],
            2 => (object) ["id" => 2, "name" => "Claw hammer", "description" => "Ash handle", "price_cents" => 1995],
        ]);
    }

    protected function product(int $id): object
    {
        return $this->products()[$id] ?? throw new CHttpException(404, "Product not found.");
    }
}
