<?php

declare(strict_types=1);

namespace Atom\View\Ast;

use Atom\View\TemplateLocation;

final readonly class ForEachNode implements ViewNodeInterface
{
    /**
     * @param ViewNodeInterface[] $children
     * @param ViewNodeInterface[] $empty
     */
    public function __construct(
        public string $source,
        public string $value,
        public ?string $key = null,
        public array $children = [],
        public array $empty = [],
        public ?TemplateLocation $location = null
    ) {
    }
}
