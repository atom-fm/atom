<?php

declare(strict_types=1);

namespace Atom\Modules\ErrorPages\Views;

use Atom\View\Component\TemplateComponent;
use Atom\View\Render\HtmlString;

final class ErrorSource extends TemplateComponent
{
    /** @var array<int, string|HtmlString> */
    public array $lines;
    public int $line;
}
