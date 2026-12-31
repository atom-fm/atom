<?php

declare(strict_types=1);

namespace App\Console;

use App\Catalogue\Products;
use Workshop\Catalogue\SampleProducts;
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
        $added = 0;
        foreach (SampleProducts::ITEMS as [$name, $description, $price]) {
            if (!$this->products->containsName($name)) {
                $this->products->save($name, $description, $price);
                $added++;
            }
        }

        $output->writeln("Added {$added} sample products.");

        return self::SUCCESS;
    }
}
