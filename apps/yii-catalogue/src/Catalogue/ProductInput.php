<?php

declare(strict_types=1);

namespace App\Catalogue;

use Atom\Yii3\Form;
use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;

abstract class ProductInput extends Form
{
    public function __construct(
        #[Length(min: 2, max: 80, lessThanMinMessage: 'Enter at least two characters.')]
        public string $name = '',
        #[Length(min: 1, max: 500, lessThanMinMessage: 'Enter a short description.')]
        public string $description = '',
        #[Regex('/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/', message: 'Enter a price such as 19.95.', skipOnEmpty: false)]
        public string $price = '',
    ) {}

    protected function fields(): array
    {
        return ["name", "description", "price"];
    }

    public function priceCents(): int
    {
        [$whole, $fraction] = array_pad(explode('.', $this->price, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
