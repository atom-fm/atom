<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class CatalogueLayout extends TemplateComponent
{
    public string $title = "";
    public ?TemplateFragment $content = null;
}
