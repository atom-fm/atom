<?php

declare(strict_types=1);

namespace App\Catalogue;

use Atom\Symfony\Form;
use Symfony\Component\Validator\Constraints as Assert;

abstract class ProductInput extends Form
{
    public function __construct(
        #[Assert\NotBlank(message: 'Enter a product name.')]
        #[Assert\Length(min: 2, max: 80, minMessage: 'Enter at least two characters.')]
        public string $name = '',
        #[Assert\NotBlank(message: 'Enter a short description.')]
        #[Assert\Length(max: 500)]
        public string $description = '',
        #[Assert\NotBlank(message: 'Enter a price.')]
        #[Assert\Regex('/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/', message: 'Enter a price such as 19.95.')]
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
