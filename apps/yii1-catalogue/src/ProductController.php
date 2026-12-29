<?php

declare(strict_types=1);

namespace Catalogue;

use Atom\Yii1\AtomViews;
use CController;

final class ProductController extends CController
{
    use AtomViews;

    public function getViewPath(): string
    {
        return dirname(__DIR__, 2) . "/yii-catalogue/src/Web/Catalogue";
    }

    public function actions(): array
    {
        $tests = [];
        if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
            require_once dirname(__DIR__, 2) . "/tests/state/Yii1.php";
            $tests["browser-state"] = \BrowserTests\Yii1\StatePage::class;
        }

        return $tests + [
            "index" => ProductsPage::class,
            "delete" => ProductsPage::class,
            "new" => ProductFormPage::class,
            "edit" => ProductFormPage::class,
        ];
    }
}
