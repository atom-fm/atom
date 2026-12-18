<?php

declare(strict_types=1);

namespace Atom\Database\Migration;

use RuntimeException;

final class MigrationDiscovery
{
    /**
     * @return MigrationDefinition[]
     */
    public function discover(MigrationOptions $options, bool $requireDirectory = false): array
    {
        if (!$options->hasSource() || !is_dir($options->directory)) {
            if ($requireDirectory) {
                throw new RuntimeException($options->hasSource()
                    ? "Migration directory '{$options->directory}' does not exist or is not a directory."
                    : "Migration directory is not configured.");
            }

            return [];
        }

        $directory = rtrim(str_replace("\\", "/", realpath($options->directory) ?: $options->directory), "/");
        $namespace = trim($options->namespace, "\\");
        $definitions = [];
        $migrationFiles = [];

        foreach ($this->files($directory) as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            $className = $this->className($directory, $namespace, $file);
            // Named migrations can be instantiated again from their loaded class.
            $migration = $className !== null && class_exists($className, false)
                ? null
                : require $file;

            if ($migration instanceof Migration) {
                $factory = static function () use ($file, $name): Migration {
                    $migration = require $file;

                    if (!$migration instanceof Migration) {
                        throw new RuntimeException("Migration '{$name}' must return a Migration instance.");
                    }

                    return $migration;
                };
            } elseif ($className !== null && class_exists($className) && is_subclass_of($className, Migration::class)) {
                $factory = static fn(): Migration => new $className();
            } else {
                continue;
            }

            if (isset($migrationFiles[$name])) {
                throw new RuntimeException("Duplicate migration name '{$name}' in '{$migrationFiles[$name]}' and '{$file}'.");
            }

            $migrationFiles[$name] = $file;
            $definitions[] = new MigrationDefinition($name, $factory);
        }

        usort($definitions, static fn(MigrationDefinition $a, MigrationDefinition $b): int => $a->name <=> $b->name);

        return $definitions;
    }

    /**
     * @return string[]
     */
    private function files(string $directory): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && $file->getExtension() === "php") {
                $files[] = str_replace("\\", "/", $file->getPathname());
            }
        }

        sort($files);

        return $files;
    }

    private function className(string $directory, string $namespace, string $file): ?string
    {
        if ($namespace === "") {
            return null;
        }

        $relative = substr($file, strlen($directory) + 1);

        if (!str_ends_with($relative, ".php")) {
            return null;
        }

        $relative = substr($relative, 0, -4);
        $class = str_replace("/", "\\", $relative);

        return $namespace . "\\" . $class;
    }
}
