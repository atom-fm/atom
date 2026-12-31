<?php

declare(strict_types=1);

namespace Atom\Page;

use Attribute;

#[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
final readonly class PageRoute
{
    public string $path;
    public ?string $name;
    public ?string $title;
    public ?string $description;
    /** @var array<class-string|object> */
    public array $middlewares;

    /**
     * @param class-string|object|array<class-string|object> $middleware
     */
    public function __construct(
        string $path,
        ?string $name = null,
        string|object|array $middleware = [],
        ?string $title = null,
        ?string $description = null,
        public bool $actions = true,
    ) {
        $this->path = $path;
        $this->name = $name;
        $this->middlewares = is_array($middleware) ? array_values($middleware) : [$middleware];
        $this->title = $title;
        $this->description = $description;
    }
}
