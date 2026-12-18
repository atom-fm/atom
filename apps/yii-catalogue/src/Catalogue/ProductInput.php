<?php

declare(strict_types=1);

namespace App\Catalogue;

use Yiisoft\Validator\Rule\Length;
use Yiisoft\Validator\Rule\Regex;

final readonly class ProductInput
{
    public function __construct(
        #[Length(min: 2, max: 80, lessThanMinMessage: 'Enter at least two characters.')]
        public string $name = '',
        #[Length(min: 1, max: 500, lessThanMinMessage: 'Enter a short description.')]
        public string $description = '',
        #[Regex('/\A[0-9]{1,6}(?:\.[0-9]{1,2})?\z/', message: 'Enter a price such as 19.95.', skipOnEmpty: false)]
        public string $price = '',
    ) {}

    public static function fromBody(array $body): self
    {
        return new self(
            self::text($body['name'] ?? null),
            self::text($body['description'] ?? null),
            self::text($body['price'] ?? null),
        );
    }

    public function priceCents(): int
    {
        [$whole, $fraction] = array_pad(explode('.', $this->price, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
