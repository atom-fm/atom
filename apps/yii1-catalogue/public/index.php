<?php

declare(strict_types=1);

use Atom\Yii1\AtomViewRenderer;
use Catalogue\CatalogueLayout;
use Atom\Yii1\PageRoutes;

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

$directories = [$root . "/src/Pages"];
if (PHP_SAPI === "cli-server" && getenv("ATOM_BROWSER_TESTS") === "1") {
    $directories[] = $root . "/tests/Pages";
}
$pages = PageRoutes::discover(...$directories);

Yii::createWebApplication([
    "id" => "yii1-catalogue",
    "basePath" => $root,
    "controllerMap" => $pages->controllerMap($root . "/../yii-catalogue/src/Web/Catalogue"),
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
            "components" => ["CatalogueLayout" => CatalogueLayout::class],
            "componentDirectory" => dirname(__DIR__, 2) . "/shared/catalogue",
            "strictComponents" => true,
        ],
        "urlManager" => [
            "urlFormat" => "path",
            "showScriptName" => false,
            "useStrictParsing" => true,
            "rules" => $pages->rules(),
        ],
    ],
])->run();
