<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionClass;

final readonly class PageRouteCompiler
{
    private const PLACEHOLDER = '~\{([a-zA-Z_]\w*)\}~';

    public function __construct(private PageActionDiscovery $actions = new PageActionDiscovery()) {}

    /**
     * @param PageDescriptor[] $routes
     * @return list<PageDescriptor>
     */
    public static function ordered(array $routes): array
    {
        $scores = array_map(static fn(PageDescriptor $page): int => self::pathScore($page->path), $routes);
        arsort($scores, SORT_NUMERIC);
        $ordered = [];
        foreach ($scores as $index => $_) {
            $ordered[] = $routes[$index];
        }
        return $ordered;
    }

    private static function pathScore(string $path): int
    {
        $score = 0;

        foreach (explode("/", trim($path, " /")) as $segment) {
            if ($segment === "") {
                continue;
            }

            $score += str_starts_with($segment, "{") && str_ends_with($segment, "}") ? 1 : 10;
        }

        return $score;
    }

    /**
     * @param PageDescriptor[] $routes
     * @return list<CompiledPageRoute>
     */
    public function compile(array $routes): array
    {
        $compiled = $paths = $names = $methods = $fields = [];
        foreach (self::ordered($routes) as $route) {
            $path = trim($route->path, "/");
            $shape = preg_replace(self::PLACEHOLDER, '{}', $path);
            $literal = preg_replace(self::PLACEHOLDER, '', $path);
            if (strpbrk($literal, "<>{}") !== false || isset($paths[$shape])) {
                throw new PageDiscoveryException("Invalid or duplicate page path: {$route->path}");
            }
            $paths[$shape] = true;
            if ($route->name !== null) {
                if (isset($names[$route->name])) {
                    throw new PageDiscoveryException("Duplicate page name: {$route->name}");
                }
                $names[$route->name] = true;
            }

            $class = $route->pageClass;
            $fields[$class] ??= $this->fields($class);
            preg_match_all(self::PLACEHOLDER, $path, $matches);
            $placeholders = [];
            foreach ($matches[1] as $key) {
                $field = $fields[$class][$key] ?? null;
                if (!$field || $field->source === "query" || isset($placeholders[$key])) {
                    throw new PageDiscoveryException("Missing or repeated path binding {{$key}} on {$class}.");
                }
                $placeholders[$key] = $field->type;
            }

            foreach ($fields[$class] as $field) {
                if ($field->source === "route" && $field->required && !isset($placeholders[$field->name])) {
                    throw new PageDiscoveryException("Missing {{$field->name}} in {$route->path} for {$class}.");
                }
            }
            $methods[$class] ??= $this->actions->methods($class);
            $compiled[] = new CompiledPageRoute(
                $route, $placeholders, $route->actions ? $methods[$class] : [], $fields[$class],
            );
        }
        return $compiled;
    }

    /**
     * @param class-string $class
     * @return array<string, PageParameter>
     */
    private function fields(string $class): array
    {
        $fields = [];
        foreach ((new ReflectionClass($class))->getProperties() as $property) {
            $field = PageParameter::fromProperty($property);
            if ($field === null) {
                continue;
            }
            if (isset($fields[$field->name])) {
                throw new PageDiscoveryException("Duplicate parameter '{$field->name}' on {$class}.");
            }
            $fields[$field->name] = $field;
        }
        return $fields;
    }
}
