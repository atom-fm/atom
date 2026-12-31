<?php

declare(strict_types=1);

use Workshop\CatalogueLayout;

return [
    "template_directory" => dirname(__DIR__, 2) . "/yii-catalogue/src/Web/Catalogue",
    "component_directory" => dirname(__DIR__, 2) . "/shared/catalogue",
    "components" => ["CatalogueLayout" => CatalogueLayout::class],
];
