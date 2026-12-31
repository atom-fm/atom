<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionClass;
use ReflectionObject;

final readonly class PageViewLocator
{
    /**
     * @param object|class-string $page
     */
    public function locate(object|string $page, ?string $directory = null): string
    {
        $reflection = is_object($page) ? new ReflectionObject($page) : new ReflectionClass($page);
        $template = null;
        if ($reflection->hasMethod("template") && $reflection->getMethod("template")->isPublic()) {
            $instance = is_object($page) ? $page : $reflection->newInstanceWithoutConstructor();
            $template = $instance->template();
        }

        if ($template !== null && $this->isAbsolutePath($template)) {
            return $this->existingPath($template);
        }

        if ($directory !== null) {
            $candidate = $directory . DIRECTORY_SEPARATOR . ($template ?? $reflection->getShortName() . ".atom.html");
            if ($template !== null || is_file($candidate)) {
                return $this->existingPath($candidate);
            }
        }

        $fileName = $reflection->getFileName();
        if ($fileName === false) {
            throw new PageViewLocatorException("Cannot locate view for page '{$reflection->getName()}'.");
        }

        $template ??= pathinfo($fileName, PATHINFO_FILENAME) . ".atom.html";
        return $this->existingPath(dirname($fileName) . DIRECTORY_SEPARATOR . $template);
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
