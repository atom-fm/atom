<?php

declare(strict_types=1);

namespace Atom\Router;

use Atom\Http\MiddlewareInterface;
use InvalidArgumentException;

final class RouteEntry
{
    private ?string $name = null;
    private ?string $title = null;
    private ?string $description = null;
    private bool $api = false;
    private string $path;
    private ?Router $router = null;
    /** @var array<class-string<MiddlewareInterface>|MiddlewareInterface> */
    private array $middlewares = [];
    /** @var object[] */
    private array $metadata = [];
    /** @var string|list<string> */
    private string|array $method;
    private RouteAction $routeAction;

    private function __construct(string $path)
    {
        $this->path = $path;
    }

    public static function create(string|array $method, string $path, mixed $handler): self
    {
        $entry = new self($path);
        $entry->method = is_string($method)
            ? strtoupper($method)
            : array_values(array_unique(array_map(strtoupper(...), $method)));
        $entry->routeAction = RouteAction::from($handler);
        return $entry;
    }

    public static function get(string $path, mixed $handler): self
    {
        return self::create("GET", $path, $handler);
    }

    public static function post(string $path, mixed $handler): self
    {
        return self::create("POST", $path, $handler);
    }

    public static function put(string $path, mixed $handler): self
    {
        return self::create("PUT", $path, $handler);
    }

    public static function patch(string $path, mixed $handler): self
    {
        return self::create("PATCH", $path, $handler);
    }

    public static function delete(string $path, mixed $handler): self
    {
        return self::create("DELETE", $path, $handler);
    }

    public static function head(string $path, mixed $handler): self
    {
        return self::create("HEAD", $path, $handler);
    }

    public static function options(string $path, mixed $handler): self
    {
        return self::create("OPTIONS", $path, $handler);
    }

    public function bindRouter(Router $router): void
    {
        if ($this->router !== null) {
            throw new InvalidArgumentException("This route entry already belongs to a router.");
        }
        $this->router = $router;
    }

    public function name(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function title(string $title): self
    {
        $this->title = $title;
        return $this;
    }

    public function description(string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getFullPath(): string
    {
        return Router::joinPaths($this->router?->getFullPath() ?? "", $this->path);
    }

    public function getRouter(): ?Router
    {
        return $this->router;
    }

    public function middleware(string|MiddlewareInterface $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    public function api(): self
    {
        $this->api = true;
        return $this;
    }

    public function isApi(): bool
    {
        return $this->api;
    }

    public function metadata(object $instance): self
    {
        $this->metadata[] = $instance;
        return $this;
    }

    /**
     * @return object[]
     */
    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function getMetadataOfType(string $typeName): ?object
    {
        foreach ($this->metadata as $meta) {
            if (get_class($meta) === $typeName) {
                return $meta;
            }
        }

        return null;
    }

    /**
     * @return object[]
     */
    public function getMetadataArrayOfType(string $typeName): array
    {
        $result = array_filter($this->metadata, function (object $item) use ($typeName): bool {
            return get_class($item) === $typeName;
        });

        return array_values($result);
    }

    /**
     * @return array<class-string<MiddlewareInterface>|MiddlewareInterface>
     */
    public function getOwnMiddlewares(): array
    {
        return $this->middlewares;
    }

    /**
     * @return array<class-string<MiddlewareInterface>|MiddlewareInterface>
     */
    public function getMiddlewares(): array
    {
        return array_merge($this->router?->getMiddlewares() ?? [], $this->middlewares);
    }

    public function action(RouteAction $action): self
    {
        $this->routeAction = $action;
        return $this;
    }

    /** @return string|list<string> */
    public function getMethod(): string|array
    {
        return $this->method;
    }

    /** @return list<string> */
    public function getMethods(): array
    {
        return is_string($this->method) ? [$this->method] : $this->method;
    }

    public function getMethodList(): string
    {
        return implode("|", $this->getMethods());
    }

    public function getRouteAction(): RouteAction
    {
        return $this->routeAction;
    }

    public function getController(): ?string
    {
        return $this->getRouteAction()->controllerType;
    }

    public function getMethodName(): ?string
    {
        return $this->getRouteAction()->methodName;
    }

    public function getClosure(): ?callable
    {
        return $this->getRouteAction()->closure;
    }

    public function isClosure(): bool
    {
        return $this->getRouteAction()->isClosure();
    }
}
