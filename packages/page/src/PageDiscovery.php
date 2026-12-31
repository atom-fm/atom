<?php

declare(strict_types=1);

namespace Atom\Page;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

final readonly class PageDiscovery
{
    /**
     * @param class-string|null $baseClass
     * @return list<PageDescriptor>
     */
    public function discover(string $directory, ?string $baseClass = null): array
    {
        if (!is_dir($directory)) {
            throw new PageDiscoveryException("Page directory '{$directory}' does not exist.");
        }

        $directory = realpath($directory) ?: $directory;
        foreach ($this->phpFiles($directory) as $file) {
            $this->loadFile($file);
        }

        // Includes can load dependencies from other directories. Check each Page's own file.
        $prefix = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        $descriptors = [];
        foreach (get_declared_classes() as $className) {
            if ($baseClass !== null && !is_subclass_of($className, $baseClass)) {
                continue;
            }

            $class = new ReflectionClass($className);
            // Class aliases appear separately in get_declared_classes().
            if (!$class->isInstantiable() || $class->getName() !== $className) {
                continue;
            }

            $file = $class->getFileName();
            if ($file === false || !str_starts_with(realpath($file) ?: $file, $prefix)) {
                continue;
            }

            foreach ($class->getAttributes(PageRoute::class) as $attribute) {
                $route = $attribute->newInstance();
                $descriptors[] = new PageDescriptor(
                    $route->path,
                    $className,
                    $route->name,
                    $route->middlewares,
                    $route->title,
                    $route->description,
                    $route->actions,
                );
            }
        }

        return $descriptors;
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function phpFiles(string $directory): iterable
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

        foreach ($iterator as $file) {
            if (!$file instanceof SplFileInfo || !$file->isFile() || $file->getExtension() !== "php") {
                continue;
            }

            yield $file;
        }
    }

    private function loadFile(SplFileInfo $file): void
    {
        require_once $file->getPathname();
    }
}
