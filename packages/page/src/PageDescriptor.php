<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class PageDescriptor
{
    /**
     * @param class-string $pageClass
     * @param array<class-string|object> $middlewares
     */
    public function __construct(
        public string $path,
        public string $pageClass,
        public ?string $name = null,
        public array $middlewares = [],
        public ?string $title = null,
        public ?string $description = null,
        public bool $actions = true,
    ) {
    }
}
