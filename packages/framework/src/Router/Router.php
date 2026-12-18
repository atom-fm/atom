<?php

declare(strict_types=1);

namespace Atom\Router;

use Atom\Http\MiddlewareInterface;
use InvalidArgumentException;

class Router
{
    private string $path = "";
    private ?Router $parent = null;
    /** @var array<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middlewares = [];
    /** @var array<RouteEntry|Router> */
    private array $items = [];

    public function __construct(string $path = "")
    {
        self::validateWildcards($path);
        $this->path = $path;
    }

    /** @return \Generator<int, RouteEntry> */
    public function routes(): \Generator
    {
        foreach ($this->items as $item) {
            if ($item instanceof RouteEntry) {
                yield $item;
            } else {
                foreach ($item->routes() as $entry) {
                    yield $entry;
                }
            }
        }
    }

    /** @return list<RouteEntry> */
    public function getAllRoutes(): array
    {
        return iterator_to_array($this->routes(), false);
    }

    /**
     * @param array<string, string|int> $parameters
     * @param array<string, mixed> $query
     */
    public function url(string $name, array $parameters = [], array $query = []): string
    {
        $path = $this->resolveNamedPath($name);
        $url = $this->buildPath($name, $path, $parameters);
        $queryString = http_build_query($query, "", "&", PHP_QUERY_RFC3986);

        return $queryString === "" ? $url : $url . "?" . $queryString;
    }

    private function resolveNamedPath(string $name): string
    {
        $path = null;
        foreach ($this->routes() as $entry) {
            if ($entry->getName() !== $name) {
                continue;
            }

            $candidate = $entry->getFullPath();
            if ($path !== null && $path !== $candidate) {
                throw new InvalidArgumentException("Route name '{$name}' matches more than one path.");
            }
            $path = $candidate;
        }

        return $path ?? throw new InvalidArgumentException("Unknown route name '{$name}'.");
    }

    /** @param array<string, string|int> $parameters */
    private function buildPath(string $name, string $path, array $parameters): string
    {
        $used = [];
        $segments = explode("/", $path);
        foreach ($segments as $index => $segment) {
            $parameter = self::parseParameter($segment);
            if ($parameter === null) {
                continue;
            }

            $key = $parameter["name"];
            $value = $parameters[$key] ?? null;
            if ($value === null) {
                throw new InvalidArgumentException("Missing parameter '{$key}' for route '{$name}'.");
            }
            if (!is_string($value) && !is_int($value)) {
                throw new InvalidArgumentException("Parameter '{$key}' for route '{$name}' must be a string or integer.");
            }

            $encoded = self::encodeParameter((string) $value, $parameter["wildcard"]);
            if ($encoded === null) {
                throw new InvalidArgumentException("Parameter '{$key}' for route '{$name}' contains an empty or dot segment.");
            }

            $segments[$index] = $encoded;
            $used[$key] = true;
        }

        $unused = array_diff_key($parameters, $used);
        if ($unused !== []) {
            $key = array_key_first($unused);
            throw new InvalidArgumentException("Unknown parameter '{$key}' for route '{$name}'.");
        }

        return implode("/", $segments);
    }

    /** @internal */
    public static function encodeParameter(string $value, bool $wildcard): ?string
    {
        $parts = $wildcard ? explode("/", $value) : [$value];
        if (array_intersect($parts, ["", ".", ".."]) !== []) {
            return null;
        }

        return implode("/", array_map(rawurlencode(...), $parts));
    }

    /**
     * @internal
     * @return array{name: string, wildcard: bool}|null
     */
    public static function parseParameter(string $segment): ?array
    {
        if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)(\*)?\}$/D', $segment, $match) !== 1) {
            return null;
        }

        return ["name" => $match[1], "wildcard" => isset($match[2])];
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getFullPath(): string
    {
        return self::joinPaths($this->parent?->getFullPath() ?? "", $this->path);
    }

    /** @internal */
    public static function joinPaths(string $prefix, string $path): string
    {
        $prefix = rtrim($prefix, " /");
        $path = ltrim($path, " /");

        if ($path === "") {
            return $prefix === "" ? "/" : $prefix;
        }

        return $prefix . "/" . $path;
    }

    public function middleware(string|MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    public function getOwnMiddlewares(): array
    {
        return $this->middlewares;
    }

    public function getMiddlewares(): array
    {
        return array_merge($this->parent?->getMiddlewares() ?? [], $this->middlewares);
    }

    /**
     * @return array<RouteEntry|Router>
     */
    public function getItems(): array
    {
        return $this->items;
    }

    /**
     * @return RouteEntry[]
     */
    public function getRoutes(): array
    {
        return array_values(array_filter($this->items, function (RouteEntry|Router $item): bool {
            return $item instanceof RouteEntry;
        }));
    }

    /** @internal Restore registrations made before a failed application bootstrap. */
    public function registrationCheckpoint(): \Closure
    {
        $items = $this->items;
        $middlewares = $this->middlewares;

        return function () use ($items, $middlewares): void {
            $this->items = $items;
            $this->middlewares = $middlewares;
        };
    }

    public function add(RouteEntry|Router $item): RouteEntry|Router
    {
        if ($item instanceof RouteEntry) {
            if (str_contains($item->getPath(), "*}")) {
                self::validateWildcards(self::joinPaths($this->getFullPath(), $item->getPath()));
            }
            $item->bindRouter($this);
        } else {
            if ($item->parent !== null) {
                throw new InvalidArgumentException("This router already has a parent.");
            }
            for ($ancestor = $this; $ancestor !== null; $ancestor = $ancestor->parent) {
                if ($ancestor === $item) {
                    throw new InvalidArgumentException("A router cannot contain itself or an ancestor.");
                }
            }

            $prefix = $this->getFullPath();
            if (str_contains($prefix, "*}")) {
                $item->validateMount($prefix);
            }
            $item->parent = $this;
        }

        $this->items[] = $item;
        return $item;
    }

    private function validateMount(string $prefix): void
    {
        $path = self::joinPaths($prefix, $this->path);
        self::validateWildcards($path);
        foreach ($this->items as $item) {
            if ($item instanceof RouteEntry) {
                self::validateWildcards(self::joinPaths($path, $item->getPath()));
            } else {
                $item->validateMount($path);
            }
        }
    }

    private static function validateWildcards(string $path): void
    {
        if (substr_count($path, "*}") < 2) {
            return;
        }

        $found = false;
        foreach (explode("/", $path) as $segment) {
            if (!(self::parseParameter($segment)["wildcard"] ?? false)) {
                continue;
            }
            if ($found) {
                throw new InvalidArgumentException("Route '{$path}' cannot contain more than one wildcard.");
            }
            $found = true;
        }
    }
}
