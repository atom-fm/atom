<?php

declare(strict_types=1);

use Atom\View\Component\Slot;
use Workshop\CatalogueLayout;

return [
    "component_directory" => dirname(__DIR__, 2) . "/shared/catalogue",
    "components" => ["CatalogueLayout" => CatalogueLayout::class, "Slot" => Slot::class],
];
