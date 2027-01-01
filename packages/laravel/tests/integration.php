<?php

declare(strict_types=1);

use Atom\Laravel\AtomServiceProvider;
use Illuminate\Config\Repository;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\View\ViewServiceProvider;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

require dirname(__DIR__) . "/vendor/autoload.php";
require __DIR__ . "/CounterPage.php";

$app = new Application(dirname(__DIR__));
$app->instance("config", new Repository(["view" => ["paths" => [__DIR__], "compiled" => sys_get_temp_dir()]]));
$app->instance("files", new Filesystem());
$app->register(ViewServiceProvider::class);
$app->register(AtomServiceProvider::class);
$app->boot();

$session = new Store("atom", new ArraySessionHandler(30));
$session->start();
$send = static function (string $method, int $item, array $body = []) use ($session): string {
    $request = Request::create("/", $method, $body);
    $request->setLaravelSession($session);
    return (new CounterPage($item))->toResponse($request)->getContent();
};

$state = "";
foreach ([["GET", 1, 0], ["POST", 1, 1], ["POST", 1, 2], ["GET", 2, 0], ["GET", 1, 0]] as [$method, $item, $expected]) {
    $html = $send($method, $item, ["_action" => "increment", "_state" => $state]);
    if (!str_contains($html, "<button") || !str_contains($html, "Count {$expected}")) {
        throw new RuntimeException("Unexpected counter: {$html}");
    }
    if (!preg_match('/name="atom-state" content="([^"]+)"/', $html, $matches)) {
        throw new RuntimeException("Expected a snapshot.");
    }
    $state = $matches[1];
}
foreach (["", "viewData", "increment(1)", "item.increment", []] as $name) {
    try {
        $send("POST", 1, ["_action" => $name]);
        throw new RuntimeException("Unexpected action accepted.");
    } catch (BadRequestHttpException) {
    }
}
try {
    $send("PUT", 1);
    throw new RuntimeException("Unexpected method accepted.");
} catch (MethodNotAllowedHttpException) {
}
echo "Laravel view, state and dispatch checks passed.\n";

Illuminate\Support\Facades\Facade::setFacadeApplication($app);
$app->instance("request", Request::create("/"));
Atom\Laravel\PageRoutes::discover(__DIR__ . "/Pages");
$routes = $app["router"]->getRoutes();
$routes->refreshNameLookups();
$visit = static function (string $slug, string $method = "GET", bool $atom = true) use ($routes, $session) {
    $request = Request::create("/articles/{$slug}", $method, $method === "POST" ? ["_action" => "advance"] : []);
    $request->setLaravelSession($session);
    if ($atom) {
        $request->headers->set("X-Requested-With", "Atom");
    }
    $route = $routes->match($request);
    $request->setRouteResolver(static fn() => $route);
    return (new Atom\Laravel\PageController())($request);
};

$update = $visit("first", "POST");
if ($update->headers->get("X-Atom-Uri") !== "/articles/second"
    || !str_contains($update->getContent(), 'href="/articles/second"')
    || !str_contains($update->getContent(), "second 1")
    || !str_contains($visit("second")->getContent(), "second 0")
    || !str_contains($visit("first")->getContent(), "first 0")) {
    throw new RuntimeException("Unexpected URI or page state after navigation.");
}
$redirect = $visit("first", "POST", false);
if ($redirect->getStatusCode() !== 303 || $redirect->headers->get("Location") !== "/articles/second") {
    throw new RuntimeException("Expected a redirect to the updated article.");
}
if (!str_contains($visit("second")->getContent(), "second 1") || !str_contains($visit("second")->getContent(), "second 0")) {
    throw new RuntimeException("Expected a one-time snapshot after redirect.");
}
echo "Laravel page discovery, URI and destination state checks passed.\n";
