<?php

declare(strict_types=1);

namespace Atom\Page;

use JsonException;
use ReflectionClass;

/**
 * Immutable per deployment. Use a fresh directory when the page code changes.
 * Store metadata outside the web root in a directory writable only by the application.
 */
final readonly class PageDiscoveryCache
{
    public function __construct(private ?string $directory = null) {}

    public static function configured(): self
    {
        return new self(getenv("ATOM_PAGE_CACHE_DIR") ?: null);
    }

    /**
     * @param list<string> $directories
     * @param class-string $baseClass
     * @return list<CompiledPageRoute>
     */
    public function routes(array $directories, string $baseClass): array
    {
        if ($this->directory === null) {
            return $this->compile($directories, $baseClass);
        }

        $paths = array_map(static fn(string $path) => realpath($path) ?: $path, $directories);
        $key = hash("sha256", serialize([1, $baseClass, $paths]));
        $file = $this->directory . "/atom-pages-{$key}.json";
        if (is_file($file)) {
            $plans = $this->read($file, $key);
            if ($plans !== null) {
                return $plans;
            }
        }

        $plans = $this->compile($directories, $baseClass);
        $rows = [];
        foreach ($plans as $plan) {
            if (array_any($plan->descriptor->middlewares, static fn($item) => !is_string($item))) {
                return $plans;
            }
            $rows[] = get_object_vars($plan) + [
                "file" => (new ReflectionClass($plan->descriptor->pageClass))->getFileName(),
            ];
        }
        $this->write($file, json_encode(["key" => $key, "plans" => $rows], JSON_THROW_ON_ERROR));
        return $plans;
    }

    /** @return list<CompiledPageRoute> */
    private function compile(array $directories, string $baseClass): array
    {
        $discovery = new PageDiscovery();
        $descriptors = [];
        foreach ($directories as $directory) {
            array_push($descriptors, ...$discovery->discover($directory, $baseClass));
        }
        return (new PageRouteCompiler())->compile($descriptors);
    }

    /** @return list<CompiledPageRoute>|null */
    private function read(string $file, string $key): ?array
    {
        $json = @file_get_contents($file);
        if ($json === false) {
            return null;
        }
        try {
            $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
            if (($data["key"] ?? null) !== $key || !is_array($data["plans"] ?? null)) {
                return null;
            }
            $plans = [];
            foreach ($data["plans"] as $row) {
                $plans[] = new CompiledPageRoute(
                    new PageDescriptor(...($row["descriptor"] ?? [])),
                    $row["placeholders"] ?? null,
                    $row["actionMethods"] ?? null,
                    array_map(static fn(array $field) => new PageParameter(...$field), $row["bindings"] ?? null),
                    $row["file"] ?? null,
                );
            }
            return $plans;
        } catch (JsonException|\Error) {
            // Rebuild truncated or incompatible metadata through normal discovery.
            return null;
        }
    }

    private function write(string $file, string $json): void
    {
        $directory = dirname($file);
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new PageDiscoveryException("Cannot create page cache directory: {$directory}");
        }
        $temporary = tempnam($directory, ".atom-pages-");
        if ($temporary === false) {
            throw new PageDiscoveryException("Cannot create a temporary page cache in {$directory}.");
        }
        try {
            if (file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $file)) {
                throw new PageDiscoveryException("Cannot publish page cache: {$file}");
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
