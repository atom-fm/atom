<?php

declare(strict_types=1);

use Atom\Slim\AtomAssets;
use Atom\Slim\AtomView;
use Atom\Slim\PageResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

require dirname(__DIR__) . "/vendor/autoload.php";
require __DIR__ . "/CounterPage.php";

$app = AppFactory::create();
$views = new AtomView(__DIR__);
$pages = new PageResponder($views);
AtomAssets::register($app);
$routes = new Atom\Slim\PageRoutes($pages, static fn(string $class) => new $class());
$routes->discover($app, __DIR__ . "/Pages");
$app->map(["GET", "POST", "PUT"], "/counter/{id}", static function (
    ServerRequestInterface $request,
    ResponseInterface $response,
    array $args,
) use ($pages): ResponseInterface {
    return $pages->respond($request, $response, new CounterPage((int) $args["id"]));
});

$send = static function (string $method, int $id, array $body, int $expected) use ($app): string {
    $request = (new ServerRequestFactory())->createServerRequest($method, "/counter/{$id}")->withParsedBody($body);
    $response = $app->handle($request);
    if ($response->getStatusCode() !== $expected) {
        throw new RuntimeException("Expected HTTP {$expected}, received " . $response->getStatusCode());
    }
    return (string) $response->getBody();
};

try {
    foreach (["atom.js", "morphdom.js", "atom-morphdom.js", "tabler.min.css", "atom-dialog.css"] as $name) {
        $request = (new ServerRequestFactory())->createServerRequest("GET", "/assets/{$name}");
        $response = $app->handle($request);
        if ($response->getStatusCode() !== 200 || $response->getBody()->getSize() === 0) {
            throw new RuntimeException("Missing asset: {$name}");
        }
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        throw new RuntimeException("Assets should not open a session.");
    }

    $html = $send("GET", 1, [], 200);
    if (!str_contains($html, "Count 0") || !preg_match('/name="_csrf" value="([^"]+)"/', $html, $matches)) {
        throw new RuntimeException("Expected a rendered counter and CSRF field.");
    }
    $token = $matches[1];
    $visit = static function (string $slug, string $method = "GET", bool $atom = true) use ($app, $token): ResponseInterface {
        $request = (new ServerRequestFactory())->createServerRequest($method, "/articles/{$slug}");
        if ($method === "POST") {
            $request = $request->withParsedBody(["_csrf" => $token, "_action" => "advance"]);
        }
        return $app->handle($atom ? $request->withHeader("X-Requested-With", "Atom") : $request);
    };
    $update = $visit("first", "POST");
    $html = (string) $update->getBody();
    if ($update->getHeaderLine("X-Atom-Uri") !== "/articles/second"
        || !str_contains($html, 'href="/articles/second"')
        || !str_contains($html, "second 1")
        || !str_contains((string) $visit("second")->getBody(), "second 0")
        || !str_contains((string) $visit("first")->getBody(), "first 0")) {
        throw new RuntimeException("Unexpected URI or state after page navigation.");
    }
    $redirect = $visit("first", "POST", false);
    if ($redirect->getStatusCode() !== 303 || $redirect->getHeaderLine("Location") !== "/articles/second") {
        throw new RuntimeException("Expected redirect to the updated article.");
    }
    if (!str_contains((string) $visit("second")->getBody(), "second 1") || !str_contains((string) $visit("second")->getBody(), "second 0")) {
        throw new RuntimeException("Expected a one-time snapshot after redirect.");
    }

    $send("POST", 1, ["_action" => "increment"], 403);
    $send("POST", 1, ["_action" => "increment", "_csrf" => ["bad"]], 403);
    $send("PUT", 1, [], 405);
    foreach (["", "viewData", "increment(1)", "item.increment", []] as $invalid) {
        $send("POST", 1, ["_action" => $invalid, "_csrf" => $token], 400);
    }
    $state = "";
    foreach ([["POST", 1, 1], ["POST", 1, 2], ["GET", 2, 0], ["GET", 1, 0]] as [$method, $id, $count]) {
        $html = $send($method, $id, [
            "_csrf" => $token,
            "_action" => "increment",
            "_state" => $state,
        ], 200);
        if (!str_contains($html, "Count {$count}")) {
            throw new RuntimeException("Unexpected count for item {$id}: {$html}");
        }
        if (!preg_match('/name="atom-state" content="([^"]+)"/', $html, $matches)) {
            throw new RuntimeException("Expected a snapshot.");
        }
        $state = $matches[1];
    }
    try {
        $views->render($app->getResponseFactory()->createResponse(), "../CounterPage");
        throw new RuntimeException("Invalid template name accepted.");
    } catch (InvalidArgumentException) {
    }
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}
echo "Slim asset, rendering, action, CSRF and state checks passed.\n";
