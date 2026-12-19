<?php

declare(strict_types=1);

namespace Atom\View\Ast;

use Atom\View\TemplateLocation;

final readonly class IfBranchNode
{
    /**
     * @param ViewNodeInterface[] $children
     */
    public function __construct(
        public string $condition,
        public array $children = [],
        public ?TemplateLocation $location = null
    ) {
    }
}
