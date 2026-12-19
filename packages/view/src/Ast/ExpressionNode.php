<?php

declare(strict_types=1);

namespace Atom\View\Ast;

use Atom\View\TemplateLocation;

final readonly class ExpressionNode implements ViewNodeInterface
{
    public function __construct(public string $expression, public ?TemplateLocation $location = null)
    {
    }
}
