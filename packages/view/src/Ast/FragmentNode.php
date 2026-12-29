<?php

declare(strict_types=1);

namespace Atom\View\Ast;

use Atom\View\TemplateLocation;

final readonly class FragmentNode implements ViewNodeInterface
{
    /**
     * @param array<int, AttributeNode|AttributeSpreadNode> $attributes
     * @param ViewNodeInterface[] $children
     */
    public function __construct(
        public string $owner,
        public string $name,
        public array $attributes = [],
        public array $children = [],
        public bool $selfClosing = false,
        public ?TemplateLocation $location = null
    ) {
    }
}
