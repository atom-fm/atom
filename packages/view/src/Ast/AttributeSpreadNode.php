<?php

declare(strict_types=1);

namespace Atom\View\Ast;

use Atom\View\TemplateLocation;

final readonly class AttributeSpreadNode
{
    public function __construct(public string $expression, public ?TemplateLocation $location = null)
    {
    }
}
