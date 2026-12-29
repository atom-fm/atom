<?php

declare(strict_types=1);

namespace Atom\View\Component;

use DirectoryIterator;
use ReflectionClass;

/** @internal */
final class ComponentDiscovery
{
    public static function collect(ComponentRegistry $registry, string $directory, ?string $namespace): void
    {
        if (!is_dir($directory) || !is_readable($directory)) {
            throw new ComponentRegistryException("Cannot read component directory '{$directory}'.");
        }

        $files = [];
        foreach (new DirectoryIterator($directory) as $file) {
            if (!$file->isDot() && !$file->isLink() && !str_starts_with($file->getFilename(), ".")) {
                $files[$file->getFilename()] = $file->getPathname();
            }
        }
        ksort($files);
        foreach ($files as $filename => $path) {
            if (is_dir($path)) {
                self::collect($registry, $path, $namespace === null ? null : $namespace . "\\" . $filename);
                continue;
            }
            if (!preg_match('/^([A-Z][a-zA-Z0-9_]*)\.(php|atom\.html)$/D', $filename, $matches)) {
                continue;
            }

            [, $name, $extension] = $matches;
            if ($extension === "atom.html") {
                // Never expose a class component's backing template independently.
                if (!isset($files[$name . ".php"])) {
                    $registry->registerTemplate($name, $path);
                }
                continue;
            }
            if ($namespace === null) {
                continue;
            }
            $class = trim($namespace . "\\" . $name, "\\");
            if (is_subclass_of($class, ComponentInterface::class) && (new ReflectionClass($class))->isInstantiable()) {
                $registry->register($name, $class);
            }
        }
    }
}
