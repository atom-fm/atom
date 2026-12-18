<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'catalogue:seed', description: 'Add sample products to the catalogue.')]
final class SeedProducts extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $samples = [
            ['Workshop Apron', 'Heavy cotton canvas with deep pockets and an adjustable neck strap.', 4200],
            ['Bench Brush', 'A beechwood handle and soft bristles for clearing dust from your work surface.', 1850],
            ['Pocket Notebook', 'A compact grid notebook for dimensions, sketches, and materials lists.', 850],
        ];
        $products = $this->entityManager->getRepository(Product::class);
        $added = 0;
        foreach ($samples as [$name, $description, $price]) {
            if ($products->findOneBy(['name' => $name]) === null) {
                $this->entityManager->persist(new Product($name, $description, $price));
                $added++;
            }
        }
        $this->entityManager->flush();
        $output->writeln("Added {$added} sample products.");

        return self::SUCCESS;
    }
}
