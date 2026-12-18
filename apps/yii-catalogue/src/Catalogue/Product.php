<?php

declare(strict_types=1);

namespace App\Catalogue;

use Yiisoft\ActiveRecord\ActiveRecord;

final class Product extends ActiveRecord
{
    public int $id;
    public string $name;
    public string $description;
    public int $price_cents;
}
