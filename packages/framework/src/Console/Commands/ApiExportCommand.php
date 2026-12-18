<?php

declare(strict_types=1);

namespace Atom\Console\Commands;

use Atom\Api\ApiModelBuilder;
use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;
use Atom\Modules\ApiExplorer\ApiExplorerOptions;
use Atom\Router\Router;
use Atom\Support\Paths;
use RuntimeException;

final readonly class ApiExportCommand
{
    public function __construct(
        private Router $router,
        private ApiModelBuilder $builder,
        private Paths $paths,
        private ConsoleOutput $console
    ) {
    }

    #[ConsoleCommand("api:export", "Export the API Explorer catalog to a JSON file")]
    public function export(string $output = "catalog.json", ?string $prefix = null): int
    {
        $file = $this->paths->resolve($output);
        if (trim($file) === "" || is_dir($file)) {
            throw new RuntimeException("Specify a file path for the API catalog.");
        }

        $catalog = $this->builder->describe($this->router, $prefix ?? $this->explorerPrefix());
        $json = json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $this->write($file, $json . "\n");

        $count = count($catalog->endpoints);
        $this->console->line("Exported {$count} " . ($count === 1 ? "endpoint" : "endpoints") . " to {$file}");
        return 0;
    }

    private function explorerPrefix(): ?string
    {
        $prefixes = [];
        foreach ($this->router->routes() as $route) {
            $options = $route->getMetadataOfType(ApiExplorerOptions::class);
            if ($options instanceof ApiExplorerOptions) {
                $prefixes[trim($options->apiPathPrefix ?? "", " /")] = true;
            }
        }

        if (count($prefixes) > 1) {
            throw new RuntimeException("Multiple API Explorer prefixes found. Specify --prefix=/api or --prefix=/ for all endpoints.");
        }

        return $prefixes === [] ? null : (string) array_key_first($prefixes);
    }

    private function write(string $file, string $json): void
    {
        $directory = dirname($file);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create API catalog directory: {$directory}");
        }

        // Publish only complete JSON, even when the mock server reads during an export.
        $temporary = @tempnam($directory, "catalog-");
        if ($temporary === false) {
            throw new RuntimeException("Cannot create a temporary API catalog in {$directory}");
        }

        try {
            if (@file_put_contents($temporary, $json) !== strlen($json) || !@rename($temporary, $file)) {
                throw new RuntimeException("Cannot write API catalog: {$file}");
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
