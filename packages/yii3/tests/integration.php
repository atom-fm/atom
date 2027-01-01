<?php

declare(strict_types=1);

use Atom\Page\PageDiscovery;
use Atom\Page\PageRouteCompiler;
use Atom\Yii3\AtomAssets;
use Atom\Yii3\AtomView;
use Atom\Yii3\PageEndpoint;
use Atom\Yii3\PageResponder;
use Atom\Yii3\PageRoutes;
use HttpSoft\Message\ResponseFactory;
use HttpSoft\Message\ServerRequest;
use HttpSoft\Message\StreamFactory;
use Yiisoft\Aliases\Aliases;
use Yiisoft\Csrf\CsrfTokenInterface;
use Psr\Container\ContainerInterface;
use Yiisoft\Router\CurrentRoute;
use Yiisoft\Router\FastRoute\UrlGenerator;
use Yiisoft\Router\RouteCollection;
use Yiisoft\Router\RouteCollector;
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
    $state = "";
    foreach ([["GET", 1, 0], ["POST", 1, 1], ["POST", 1, 2], ["GET", 2, 0], ["GET", 1, 0]] as [$method, $id, $count]) {
        $request = new ServerRequest(method: $method, parsedBody: ["_action" => "increment", "_state" => $state]);
        $response = $pages->respond($request, new CounterPage($id));
        $html = (string) $response->getBody();
        if (!str_contains($html, "<button") || !str_contains($html, "Count {$count}")) {
            throw new RuntimeException("Unexpected counter: {$html}");
        }
        if (!preg_match('/name="atom-state" content="([^"]+)"/', $html, $matches)) {
            throw new RuntimeException("Expected a snapshot.");
        }
        $state = $matches[1];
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

    $routes = PageRoutes::discover(__DIR__ . "/Pages");
    $collection = new RouteCollection((new RouteCollector())->addRoute(...$routes));
    $urls = new UrlGenerator($collection);
    [$plan] = (new PageRouteCompiler())->compile((new PageDiscovery())->discover(__DIR__ . "/Pages"));
    $container = new class implements ContainerInterface {
        public function has(string $id): bool { return false; }
        public function get(string $id): mixed { throw new LogicException("Unexpected dependency: {$id}"); }
    };
    $visit = static function (string $slug, string $method = "GET", bool $atom = true)
        use ($collection, $container, $urls, $pages, $responses, $plan) {
        $current = new CurrentRoute();
        $current->setRouteWithArguments($collection->getRoute("article"), ["slug" => $slug]);
        $endpoint = new PageEndpoint($container, $current, $urls, $pages, $responses);
        $request = new ServerRequest(method: $method, parsedBody: ["_action" => "advance"]);
        return $endpoint->handle($atom ? $request->withHeader("X-Requested-With", "Atom") : $request, $plan);
    };
    $update = $visit("first", "POST");
    if ($update->getHeaderLine("X-Atom-Uri") !== "/articles/second"
        || !str_contains((string) $update->getBody(), 'href="/articles/second"')
        || !str_contains((string) $update->getBody(), "second 1")
        || !str_contains((string) $visit("second")->getBody(), "second 0")
        || !str_contains((string) $visit("first")->getBody(), "first 0")) {
        throw new RuntimeException("Unexpected updated page URI or restored state.");
    }
    $redirect = $visit("first", "POST", false);
    if ($redirect->getStatusCode() !== 303 || $redirect->getHeaderLine("Location") !== "/articles/second") {
        throw new RuntimeException("Expected a redirect to the updated article.");
    }
    if (!str_contains((string) $visit("second")->getBody(), "second 1") || !str_contains((string) $visit("second")->getBody(), "second 0")) {
        throw new RuntimeException("Expected a one-time snapshot after redirect.");
    }
} finally {
    $session->destroy();
}
echo "Yii 3 asset, rendering, state, routing, two-way URI and dispatch checks passed.\n";
