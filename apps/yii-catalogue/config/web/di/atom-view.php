<?php

declare(strict_types=1);

use App\Shared\Layout\Catalogue\CatalogueLayout;
use Atom\Components\Components;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;

return [
    ViewRenderer::class => static function (): ViewRenderer {
        $components = (new ComponentRegistry())->import(Components::definitions());
        $components->register('CatalogueLayout', CatalogueLayout::class);

        return new ViewRenderer(components: $components->seal());
    },
];
