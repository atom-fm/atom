<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Product
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 80)]
        public string $name,
        #[ORM\Column(type: 'text')]
        public string $description,
        #[ORM\Column]
        public int $price_cents,
    ) {}
}
