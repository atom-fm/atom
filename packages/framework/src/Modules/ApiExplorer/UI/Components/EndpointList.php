<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer\UI\Components;

use Atom\Modules\ApiExplorer\UI\Models\ApiOperationDescriptor;
use Atom\View\Component\TemplateComponent;

final class EndpointList extends TemplateComponent
{
    /** @var ApiOperationDescriptor[] */
    public array $operations = [];
    public int $selectedIndex = 0;

    public function linkFor(int $index): string
    {
        return "?id=" . $index;
    }

    public function itemClass(int $index): string
    {
        return "list-group-item list-group-item-action d-flex justify-content-between" . ($index === $this->selectedIndex ? " active" : "");
    }
}
