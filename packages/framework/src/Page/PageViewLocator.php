<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionClass;
use ReflectionObject;

final readonly class PageViewLocator
{
    /**
     * @param Page|class-string<Page> $page
     */
    public function locate(Page|string $page): string
    {
        $reflection = is_object($page) ? new ReflectionObject($page) : new ReflectionClass($page);
        $template = is_object($page) ? $page->template() : $this->customTemplate($reflection);

        if ($template !== null && $this->isAbsolutePath($template)) {
            return $this->existingPath($template);
        }

        $fileName = $reflection->getFileName();
        if ($fileName === false) {
            throw new PageViewLocatorException("Cannot locate view for page '{$reflection->getName()}'.");
        }

        $template ??= pathinfo($fileName, PATHINFO_FILENAME) . ".atom.html";
        return $this->existingPath(dirname($fileName) . DIRECTORY_SEPARATOR . $template);
    }

    /**
     * @param ReflectionClass<Page> $reflection
     */
    private function customTemplate(ReflectionClass $reflection): ?string
    {
        $page = $reflection->newInstanceWithoutConstructor();

        return $page->template();
    }

    private function existingPath(string $path): string
    {
        if (!is_file($path)) {
            throw new PageViewLocatorException("Cannot find page view '{$path}'.");
        }

        return $path;
    }

    private function isAbsolutePath(string $path): bool
    {
        return preg_match('/^[A-Za-z]:[\\\\\\/]/', $path) === 1
            || str_starts_with($path, DIRECTORY_SEPARATOR);
    }
}
