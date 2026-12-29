<?php

declare(strict_types=1);

use Atom\Yii3\AtomAssets;
use Atom\Yii3\AtomView;
use Atom\Yii3\PageResponder;
use HttpSoft\Message\ResponseFactory;
use HttpSoft\Message\ServerRequest;
use HttpSoft\Message\StreamFactory;
use Yiisoft\Aliases\Aliases;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Session\Session;

require dirname(__DIR__) . "/vendor/autoload.php";
require __DIR__ . "/CounterPage.php";

$responses = new ResponseFactory();
$assets = new AtomAssets($responses, new StreamFactory());
foreach (["client", "morphdom", "morphdomAdapter", "tabler", "dialog"] as $asset) {
    if ($assets->$asset()->getBody()->getSize() === 0) {
        throw new RuntimeException("Empty asset {$asset}");
    }
}

$view = new AtomView(AtomView::renderer(), $responses, new Aliases());
$session = new Session();
$csrf = new class implements CsrfTokenInterface {
    public function getValue(): string { return "fixture"; }
    public function validate(string $token): bool { return $token === "fixture"; }
};
$pages = new PageResponder($view, $session, $csrf, $responses);
try {
    foreach ([["GET", 1, 0], ["POST", 1, 1], ["GET", 2, 0], ["GET", 1, 1]] as [$method, $id, $count]) {
        $request = new ServerRequest(method: $method, parsedBody: ["_action" => "increment", "_state" => "ignored"]);
        $response = $pages->respond($request, new CounterPage($id));
        $html = (string) $response->getBody();
        if (!str_contains($html, "<button") || !str_contains($html, "Count {$count}")) {
            throw new RuntimeException("Unexpected counter: {$html}");
        }
    }
    foreach (["", "viewData", "increment(1)", "item.increment", []] as $invalid) {
        $request = new ServerRequest(method: "POST", parsedBody: ["_action" => $invalid]);
        if ($pages->respond($request, new CounterPage(1))->getStatusCode() !== 400) {
            throw new RuntimeException("Expected rejection of invalid action.");
        }
    }
    if ($pages->respond(new ServerRequest(method: "PUT"), new CounterPage(1))->getStatusCode() !== 405) {
        throw new RuntimeException("Unsupported HTTP method accepted.");
    }
} finally {
    $session->destroy();
}
echo "Yii 3 asset, rendering, state and dispatch checks passed.\n";
