<?php

declare(strict_types=1);

use Catalogue\CatalogueLayout;
use Atom\Yii2\AtomViewRenderer;
use yii\web\Application;

require dirname(__DIR__) . "/vendor/autoload.php";
require dirname(__DIR__) . "/vendor/yiisoft/yii2/Yii.php";

if (PHP_SAPI === "cli-server") {
    $path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
    if (preg_match("~^/assets/[a-zA-Z0-9_-]+/[a-zA-Z0-9_.-]+\.(css|js)$~D", $path)) {
        return false;
    }
}
(new Application([
    "id" => "yii2-catalogue",
    "basePath" => dirname(__DIR__),
    "controllerNamespace" => "Catalogue",
    "defaultRoute" => "product/index",
    "layout" => "main.php",
    "components" => [
        "request" => [
            "cookieValidationKey" => getenv("CATALOGUE_COOKIE_KEY") ?: throw new RuntimeException("Set CATALOGUE_COOKIE_KEY."),
            "scriptUrl" => "/index.php",
        ],
        "session" => ["name" => "yii2catalogue"],
        "view" => [
            "defaultExtension" => "atom.html",
            "renderers" => [
                "html" => [
                    "class" => AtomViewRenderer::class,
                    "components" => ["CatalogueLayout" => CatalogueLayout::class, "Slot" => \Atom\View\Component\Slot::class],
                    "componentDirectory" => dirname(__DIR__, 2) . "/shared/catalogue",
                    "strictComponents" => true,
                ],
            ],
        ],
        "urlManager" => [
            "enablePrettyUrl" => true,
            "showScriptName" => false,
            "enableStrictParsing" => true,
            "rules" => [
                ...(getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server"
                    ? ["GET,POST browser-state" => "product/browser-state"] : []),
                "GET " => "product/index",
                "GET products" => "product/index",
                "GET,POST products/new" => "product/new",
                "GET,POST products/<id:\d+>/edit" => "product/edit",
                "GET,POST products/<id:\d+>/delete" => "product/delete",
            ],
        ],
    ],
]))->run();
