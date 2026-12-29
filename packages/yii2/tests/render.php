<?php

declare(strict_types=1);

use Atom\Yii2\AtomViewRenderer;
use yii\base\InvalidConfigException;
use yii\base\View;
use yii\console\Application;

require dirname(__DIR__) . "/vendor/autoload.php";
require dirname(__DIR__) . "/vendor/yiisoft/yii2/Yii.php";

new Application(["id" => "renderer-test", "basePath" => __DIR__]);
$view = new View([
    "defaultExtension" => "atom.html",
    "renderers" => ["html" => AtomViewRenderer::class],
]);

$html = $view->render("@app/button", ["label" => "<Edit>"]);
if (!str_contains($html, "<button") || !str_contains($html, "&lt;Edit&gt;")) {
    throw new RuntimeException("Expected a rendered Button with escaped text. Got {$html}");
}

if (trim($view->render("@app/native")) !== "Native PHP") {
    throw new RuntimeException("Yii PHP fallback failed.");
}

try {
    $view->renderFile(__DIR__ . "/plain.html");
    throw new RuntimeException("Plain HTML should not be evaluated as Atom markup.");
} catch (InvalidConfigException) {
    echo "Renderer checks passed.\n";
}

$directory = sys_get_temp_dir() . "/atom-yii2-" . bin2hex(random_bytes(8));
mkdir($directory);
try {
    Yii::$app->set("assetManager", [
        "class" => yii\web\AssetManager::class,
        "basePath" => $directory,
        "baseUrl" => "/published",
    ]);
    $web = new yii\web\View();
    Atom\Yii2\AtomClientAsset::register($web);
    Atom\Yii2\AtomClientAsset::register($web);
    ob_start();
    $web->beginPage();
    $web->head();
    $web->beginBody();
    $web->endBody();
    $web->endPage();
    $page = ob_get_clean();

    preg_match_all('~<script src="/published/([^"]+)" defer></script>~', $page, $matches);
    if (array_map("basename", $matches[1]) !== ["atom.js", "morphdom.js", "atom-morphdom.js"]) {
        throw new RuntimeException("Unexpected client scripts: {$page}");
    }
    foreach ($matches[1] as $file) {
        if (!is_file("{$directory}/{$file}")) {
            throw new RuntimeException("Missing published script: {$file}");
        }
    }
    echo "Asset checks passed.\n";
} finally {
    yii\helpers\FileHelper::removeDirectory($directory);
}
