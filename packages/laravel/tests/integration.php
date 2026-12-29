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

foreach ([["GET", 1, 0], ["POST", 1, 1], ["GET", 2, 0], ["GET", 1, 1]] as [$method, $item, $expected]) {
    $html = $send($method, $item, ["_action" => "increment", "_state" => "ignored"]);
    if (!str_contains($html, "<button") || !str_contains($html, "Count {$expected}")) {
        throw new RuntimeException("Unexpected counter: {$html}");
    }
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
