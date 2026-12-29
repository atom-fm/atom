<?php

declare(strict_types=1);

use Atom\Yii1\AtomViewRenderer;
use Catalogue\CatalogueLayout;
use Catalogue\ProductController;

if (PHP_SAPI === "cli-server") {
    $path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
    if (preg_match("~^/assets/[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.(css|js)$~D", $path)) {
        return false;
    }
}

$root = dirname(__DIR__);
require $root . "/vendor/autoload.php";
require $root . "/vendor/yiisoft/yii/framework/yii.php";
require $root . "/../yii2-catalogue/src/CatalogueLayout.php";

$rules = [
    "" => "product/index",
    "products" => "product/index",
    "products/new" => "product/new",
    "products/<id:\d+>/edit" => "product/edit",
    "products/<id:\d+>/delete" => "product/delete",
];
if (PHP_SAPI === "cli-server" && getenv("ATOM_BROWSER_TESTS") === "1") {
    $rules["browser-state"] = "product/browser-state";
}

Yii::createWebApplication([
    "id" => "yii1-catalogue",
    "basePath" => $root,
    "controllerMap" => ["product" => ProductController::class],
    "components" => [
        "request" => [
            "scriptUrl" => "/index.php",
            "enableCookieValidation" => true,
            "enableCsrfValidation" => true,
            "csrfTokenName" => "_csrf",
        ],
        "securityManager" => [
            "validationKey" => getenv("CATALOGUE_COOKIE_KEY") ?: throw new RuntimeException("Set CATALOGUE_COOKIE_KEY."),
        ],
        "session" => ["sessionName" => "yii1catalogue"],
        "viewRenderer" => [
            "class" => AtomViewRenderer::class,
            "components" => ["CatalogueLayout" => CatalogueLayout::class, "Slot" => \Atom\View\Component\Slot::class],
            "componentDirectory" => dirname(__DIR__, 2) . "/shared/catalogue",
            "strictComponents" => true,
        ],
        "urlManager" => [
            "urlFormat" => "path",
            "showScriptName" => false,
            "useStrictParsing" => true,
            "rules" => $rules,
        ],
    ],
])->run();
