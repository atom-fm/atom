<?php

declare(strict_types=1);

use Atom\Yii2\AtomViewRenderer;
use Atom\Yii2\PageBootstrap;
use yii\web\Application;
use yii\web\Controller;

require dirname(__DIR__) . "/vendor/autoload.php";
require dirname(__DIR__) . "/vendor/yiisoft/yii2/Yii.php";
require __DIR__ . "/CounterPage.php";

$app = new Application([
    "id" => "page-test",
    "basePath" => __DIR__,
    "layout" => false,
    "bootstrap" => [["class" => PageBootstrap::class, "directory" => "@app/routes"]],
    "components" => [
        "urlManager" => ["enablePrettyUrl" => true, "enableStrictParsing" => true, "showScriptName" => false],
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
    $state = "";
    foreach ([["GET", 1, 0], ["POST", 1, 1], ["POST", 1, 2], ["GET", 2, 0], ["GET", 1, 0]] as [$method, $item, $expected]) {
        $_SERVER["REQUEST_METHOD"] = $method;
        $app->request->setBodyParams(["_action" => "increment", "_state" => $state]);
        $html = (new CounterPage("show", $controller))->run($item);
        if (!str_contains($html, "Count {$expected}")) {
            throw new RuntimeException("Unexpected {$method} state for item {$item}: {$html}");
        }
        if (!preg_match('/name="atom-state" content="([^"]+)"/', $html, $matches)) {
            throw new RuntimeException("Expected a snapshot.");
        }
        $state = $matches[1];
    }

    $_SERVER["REQUEST_METHOD"] = "GET";
    foreach (["new" => "create", "first" => "first"] as $slug => $expected) {
        $app->request->setPathInfo("articles/{$slug}");
        $app->request->setQueryParams([]);
        [$route, $params] = $app->request->resolve();
        $html = $app->runAction($route, $params);
        if (!str_contains($html, "Example {$expected}")) {
            throw new RuntimeException("Unexpected routed page: {$html}");
        }
    }
    if ($app->urlManager->createUrl(["atom-page/article", "slug" => "hello"]) !== "/articles/hello") {
        throw new RuntimeException("Named route generation failed.");
    }

    $_SERVER["REQUEST_METHOD"] = "POST";
    $app->request->headers->set("X-Requested-With", "Atom");
    $app->request->setBodyParams(["_action" => "advance", "_csrf" => $app->request->csrfToken]);
    $html = $app->runAction($route, $params);
    if ($app->response->headers->get("X-Atom-Uri") !== "/articles/second"
        || !str_contains($html, "Example second 1")) {
        throw new RuntimeException("Expected a fresh page at the updated path.");
    }

    $_SERVER["REQUEST_METHOD"] = "GET";
    foreach (["first" => 0, "second" => 0] as $slug => $visits) {
        $app->request->setPathInfo("articles/{$slug}");
        $app->request->setQueryParams([]);
        [$route, $params] = $app->request->resolve();
        if (!str_contains($app->runAction($route, $params), "Example {$slug} {$visits}")) {
            throw new RuntimeException("Wrong URI state for {$slug}.");
        }
    }
} finally {
    $app->session->destroy();
}
echo "Page checks passed.\n";
