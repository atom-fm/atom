<?php

declare(strict_types=1);

namespace Showcase\Components;

use Atom\View\Component\TemplateComponent;

final class ErrorPreview extends TemplateComponent
{
    /** @var array{id: string, heading: string, code: string, title: string, description: string} */
    public array $example;
}
