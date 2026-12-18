<?php

declare(strict_types=1);

namespace App\Console;

use App\Catalogue\Products;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'catalogue:seed', description: 'Add sample products to the catalogue.')]
final class SeedProducts extends Command
{
    public function __construct(private readonly Products $products)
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

        $added = 0;
        foreach ($samples as [$name, $description, $price]) {
            if (!$this->products->containsName($name)) {
                $this->products->save($name, $description, $price);
                $added++;
            }
        }

        $output->writeln("Added {$added} sample products.");

        return self::SUCCESS;
    }
}
