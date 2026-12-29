<?php

declare(strict_types=1);

use Atom\Yii2\AtomViewRenderer;
use yii\web\Application;
use yii\web\Controller;

require dirname(__DIR__) . "/vendor/autoload.php";
require dirname(__DIR__) . "/vendor/yiisoft/yii2/Yii.php";
require __DIR__ . "/CounterPage.php";

$app = new Application([
    "id" => "page-test",
    "basePath" => __DIR__,
    "layout" => false,
    "components" => [
        "request" => [
            "scriptUrl" => "/index.php",
            "scriptFile" => __FILE__,
            "cookieValidationKey" => bin2hex(random_bytes(32)),
        ],
        "view" => ["renderers" => ["html" => AtomViewRenderer::class]],
    ],
]);
$controller = new Controller("counter", $app);
try {
    foreach ([["GET", 1, 0], ["POST", 1, 1], ["GET", 2, 0], ["GET", 1, 1]] as [$method, $item, $expected]) {
        $_SERVER["REQUEST_METHOD"] = $method;
        $app->request->setBodyParams(["_action" => "increment", "_state" => "ignored"]);
        $html = (new CounterPage("show", $controller))->run($item);
        if (!str_contains($html, "Count {$expected}")) {
            throw new RuntimeException("Unexpected {$method} state for item {$item}: {$html}");
        }
    }
} finally {
    $app->session->destroy();
}
echo "Page checks passed.\n";
