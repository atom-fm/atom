<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Support\Paths;
use RuntimeException;

final class PageRouteCache
{
    public const FILE = "@root/storage/page-routes.php";

    /** @return array<string, array{list<PageDescriptor>, array<class-string<Page>, string[]>}> */
    public static function load(Paths $paths): array
    {
        $file = $paths->resolve(self::FILE);
        if (!is_file($file)) {
            return [];
        }

        $directories = [];
        foreach (require $file as $directory => [$rows, $methods]) {
            $descriptors = array_map(static fn(array $row): PageDescriptor => new PageDescriptor(...$row), $rows);
            $directories[$directory] = [$descriptors, $methods];
        }

        return $directories;
    }

    public static function clear(Paths $paths): void
    {
        $file = $paths->resolve(self::FILE);
        if (is_file($file) && !unlink($file)) {
            throw new RuntimeException("Cannot clear page route cache: {$file}");
        }
    }

    public function build(PageRegistry $pages, Paths $paths): string
    {
        $discovery = new PageDiscovery();
        $actions = new PageActionDiscovery();
        $directories = [];
        foreach ($pages->directories() as $directory) {
            $key = $directory->directory;
            if (!array_key_exists($key, $directories)) {
                $directories[$key] = $this->compile($discovery->discover($paths->resolve($key), Page::class), $actions);
            }
        }

        return $this->write($paths->resolve(self::FILE), array_filter($directories));
    }

    /**
     * @param PageDescriptor[] $descriptors
     * @return array{list<array<string, mixed>>, array<class-string<Page>, string[]>}|null
     */
    private function compile(array $descriptors, PageActionDiscovery $actions): ?array
    {
        $rows = [];
        $methods = [];
        foreach ($descriptors as $descriptor) {
            foreach ($descriptor->middlewares as $middleware) {
                if (!is_string($middleware)) {
                    // Middleware instances must be constructed during live discovery.
                    return null;
                }
            }

            $rows[] = get_object_vars($descriptor);
            $methods[$descriptor->pageClass] ??= $actions->methods($descriptor->pageClass);
        }

        return [$rows, $methods];
    }

    /** @param array<string, array> $directories */
    private function write(string $file, array $directories): string
    {
        $parent = dirname($file);
        if (!is_dir($parent) && !mkdir($parent, 0775, true) && !is_dir($parent)) {
            throw new RuntimeException("Cannot create page route cache directory: {$parent}");
        }
        $temporary = tempnam($parent, "page-routes-");
        if ($temporary === false) {
            throw new RuntimeException("Cannot create a temporary page route cache.");
        }

        try {
            $source = "<?php\n\nreturn " . var_export($directories, true) . ";\n";
            if (file_put_contents($temporary, $source) !== strlen($source) || !chmod($temporary, 0666 & ~umask())
                || !rename($temporary, $file)) {
                throw new RuntimeException("Cannot write page route cache: {$file}");
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }

        if (function_exists("opcache_invalidate")) {
            opcache_invalidate($file, true);
        }

        return $file;
    }
}
