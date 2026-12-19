<?php

declare(strict_types=1);

namespace Atom\View\Ast;

use Atom\View\TemplateLocation;

final readonly class AttributeNode
{
    public function __construct(
        public string $name,
        public string|bool|ExpressionNode $value = true,
        public ?TemplateLocation $location = null
    ) {
    }
}
