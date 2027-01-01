<?php

declare(strict_types=1);

use Atom\Page\PageAction;
use Atom\Page\State;
use Atom\Page\Uri;
use Atom\Yii1\AtomViewRenderer;
use Atom\Yii1\AtomViews;
use Atom\Yii1\ControllerPage;
use Atom\Yii1\Redirect;
use Atom\Yii1\Tests\Site;

require dirname(__DIR__) . "/vendor/autoload.php";
require_once __DIR__ . "/Site.php";
define("YII_ENABLE_EXCEPTION_HANDLER", false);
require dirname(__DIR__) . "/vendor/yiisoft/yii/framework/yii.php";

final class CounterPage extends ControllerPage
{
    #[Uri]
    public int $item;

    #[State]
    public int $count = 0;

    public function run(int $item): void
    {
        $this->item = $item;
        $this->respond();
    }

    #[PageAction]
    public function add(int $amount, bool $leave = false): ?Redirect
    {
        $this->count += $amount;
        return $leave ? new Redirect("/done") : null;
    }

    protected function viewData(): array
    {
        return ["label" => "<counter>"];
    }
}

final class CounterController extends CController
{
    use AtomViews;

    public $layout = false;

    public function getViewPath(): string
    {
        return __DIR__;
    }
}

$_SERVER["SCRIPT_NAME"] = "/index.php";
$_SERVER["HTTP_HOST"] = "localhost";
$pages = Atom\Yii1\PageRoutes::discover(__DIR__ . "/Pages");
$site = new Site("Example");
$app = Yii::createWebApplication([
    "controllerMap" => $pages->controllerMap(pageFactory: static fn(string $class) => new $class($site)),
    "basePath" => __DIR__,
    "components" => [
        "request" => ["scriptUrl" => "/index.php", "enableCsrfValidation" => true],
        "urlManager" => [
            "urlFormat" => "path",
            "showScriptName" => false,
            "useStrictParsing" => true,
            "rules" => $pages->rules(),
        ],
        "viewRenderer" => ["class" => AtomViewRenderer::class],
    ],
]);

function sendPage(string $method, int $item, mixed $action = null, string $state = ""): string
{
    $_SERVER["REQUEST_METHOD"] = $method;
    $_GET = ["item" => $item];
    $_POST = ["_action" => $action, "_state" => $state];
    $controller = new CounterController("counter");
    ob_start();
    try {
        $controller->runAction(new CounterPage($controller, "show"));
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
}

try {
    $visit = static function (string $slug, string $method = "GET", bool $atom = true) use ($app, $pages): string {
        http_response_code(200);
        $_SERVER["REQUEST_METHOD"] = $method;
        $_SERVER["HTTP_X_REQUESTED_WITH"] = $atom ? "Atom" : "";
        $_GET = ["slug" => $slug];
        $_POST = $method === "POST" ? ["_action" => "advance"] : [];
        ob_start();
        try {
            $app->runController(array_values($pages->rules())[0]);
            return ob_get_contents();
        } finally {
            ob_end_clean();
        }
    };
    $update = $visit("first", "POST");
    if (!str_contains($update, 'href="/articles/second"')
        || !str_contains($update, "Example second 1")
        || !str_contains($visit("second"), "Example second 0")
        || !str_contains($visit("first"), "Example first 0")) {
        throw new RuntimeException("Unexpected URI or session state after navigation: {$update}");
    }
    if ($visit("first", "POST", false) !== "" || http_response_code() !== 303) {
        throw new RuntimeException("Expected a redirect for an ordinary form submission.");
    }
    if (!str_contains($visit("second"), "Example second 1") || !str_contains($visit("second"), "Example second 0")) {
        throw new RuntimeException("Expected a one-time snapshot after redirect.");
    }
    http_response_code(200);
    $includePath = Yii::$enableIncludePath;
    $html = sendPage("GET", 1, "add(9)");
    foreach (["<main>", "<button", "Count 0", "&lt;counter&gt;"] as $part) {
        if (!str_contains($html, $part)) {
            throw new RuntimeException("Missing {$part} in {$html}");
        }
    }
    if (Yii::$enableIncludePath !== $includePath) {
        throw new RuntimeException("Rendering changed the Yii autoloader.");
    }
    $controller = new CounterController("counter");
    if ($controller->render("fallback", ["label" => "<value>"], true) !== "&lt;value&gt;") {
        throw new RuntimeException("Native PHP views must still work.");
    }

    $updated = sendPage("POST", 1, "add(3)");
    if (!str_contains($updated, "Count 3")
        || !preg_match('/name="atom-state" content="([^"]+)"/', $updated, $matches)
        || !str_contains(sendPage("POST", 1, "add(4)", $matches[1]), "Count 7")
        || sendPage("POST", 1, "add(4, true)") !== ""
        || http_response_code() !== 303
        || !str_contains(sendPage("GET", 2), "Count 0")
        || !str_contains(sendPage("GET", 1), "Count 0")) {
        throw new RuntimeException("Unexpected action, redirect or session state.");
    }

    foreach ([["POST", "run", 400], ["POST", "add(false)", 400], ["POST", [], 400], ["PUT", null, 405]] as [$method, $action, $status]) {
        try {
            sendPage($method, 1, $action);
            throw new RuntimeException("Unexpected action accepted.");
        } catch (CHttpException $error) {
            if ($error->statusCode !== $status) {
                throw $error;
            }
        }
    }
} finally {
    $app->session->destroy();
}
echo "Yii 1.1 template, component, PHP fallback, action, redirect and state checks passed.\n";
