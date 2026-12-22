<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Components;

use Atom\Modules\Diagnostics\Pages\DiagnosticsPage;
use Atom\View\Component\TemplateComponent;

final class QueryEntries extends TemplateComponent
{
    public ?DiagnosticsPage $page = null;
    /** @var list<array<string, mixed>> */
    public array $queries = [];
}
