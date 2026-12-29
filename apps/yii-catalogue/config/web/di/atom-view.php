<?php

declare(strict_types=1);

use App\Shared\Layout\Catalogue\CatalogueLayout;
use Atom\View\Render\ViewRenderer;
use Atom\Yii3\AtomView;

return [
    ViewRenderer::class => static fn (): ViewRenderer => AtomView::renderer([
        "CatalogueLayout" => CatalogueLayout::class,
        "Slot" => \Atom\View\Component\Slot::class,
    ], componentDirectory: dirname(__DIR__, 4) . "/shared/catalogue", strictComponents: true),
];
