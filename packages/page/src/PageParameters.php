<?php

declare(strict_types=1);

namespace Atom\Page;

/** Values are resolved before session lookup and assigned after state restoration. */
final readonly class PageParameters
{
    /**
     * @param array<string, int|string|null> $values Property names to typed values
     * @param array<string, int|string|null> $identity URI names to typed values
     */
    public function __construct(
        private array $values,
        public array $identity,
        public ?CompiledPageRoute $route = null,
        private array $fixed = [],
    ) {}

    /** @return array<string, int|string> Values for the host URL generator. */
    public function urlValues(object $page, array $overrides = []): array
    {
        if ($this->route === null) {
            throw new PageActionException("Page URL requires a compiled route.");
        }
        return $this->route->urlValues($page, $this->fixed, $overrides);
    }

    public function bind(object $page): void
    {
        foreach ($this->values as $property => $value) {
            $page->$property = $value;
        }
    }
}
