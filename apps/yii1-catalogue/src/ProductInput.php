<?php

declare(strict_types=1);

namespace Catalogue;

use CFormModel;

final class ProductInput extends CFormModel
{
    public string $name = "";
    public string $description = "";
    public string $price = "";

    public function rules(): array
    {
        return [
            ["name, description, price", "filter", "filter" => "trim"],
            ["name, description, price", "required"],
            ["name", "length", "max" => 80],
            ["description", "length", "max" => 500],
            ["price", "match", "pattern" => '/^\d{1,8}(?:\.\d{1,2})?$/D'],
        ];
    }
}
