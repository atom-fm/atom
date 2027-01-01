<?php

declare(strict_types=1);

use Atom\Page\PageDiscovery;
use Atom\Page\PageRouteCompiler;
use Atom\Symfony\AtomView;
use Atom\Symfony\PageController;
use Atom\Symfony\Tests\Article;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Atom\Symfony\PageResponder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Security\Csrf\TokenStorage\SessionTokenStorage;

require dirname(__DIR__) . "/vendor/autoload.php";
require __DIR__ . "/CounterPage.php";

$kernel = new class implements HttpKernelInterface {
    public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
    {
        throw new LogicException("Unexpected subrequest.");
    }
};
$session = new Session(new MockArraySessionStorage());
$stack = new RequestStack();
$csrf = new CsrfTokenManager(storage: new SessionTokenStorage($stack));
$responder = new PageResponder(new AtomView(__DIR__), $csrf);

$send = static function (mixed $model, ?array $body = null) use ($kernel, $session, $stack, $responder): ?Response {
    $request = Request::create("/", $body === null ? "GET" : "POST", $body ?? []);
    $request->setSession($session);
    $stack->push($request);
    try {
        $event = new ViewEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $model);
        $responder($event);
        return $event->getResponse();
    } finally {
        $stack->pop();
    }
};

if ($send(["ordinary" => "result"]) !== null) {
    throw new RuntimeException("Unexpected response for non-Page result.");
}
$html = $send(new CounterPage(1))->getContent();
if (!str_contains($html, "<button") || !preg_match('/name="_csrf" value="([^"]+)"/', $html, $matches)) {
    throw new RuntimeException("Expected a rendered component and token.");
}
$form = ["_csrf" => $matches[1], "_action" => "increment"];
foreach ([[1, $form, 1], [1, $form, 2], [2, null, 0], [1, null, 0]] as [$id, $body, $count]) {
    if ($body !== null) {
        if (!preg_match('/name="atom-state" content="([^"]+)"/', $html, $state)) {
            throw new RuntimeException("Expected a snapshot.");
        }
        $body["_state"] = $state[1];
    }
    $html = $send(new CounterPage($id), $body)->getContent();
    if (!str_contains($html, "Count {$count}")) {
        throw new RuntimeException("Unexpected state for item {$id}.");
    }
}
try {
    $send(new CounterPage(2), $form);
    throw new RuntimeException("Accepted a token for another item.");
} catch (AccessDeniedHttpException) {
}
foreach (["", "viewData", "increment(1)", "item.increment", []] as $name) {
    try {
        $send(new CounterPage(1), ["_action" => $name] + $form);
        throw new RuntimeException("Unexpected action accepted.");
    } catch (BadRequestHttpException) {
    }
}
echo "Symfony view, action, CSRF and state checks passed.\n";

[$plan] = (new PageRouteCompiler())->compile((new PageDiscovery())->discover(__DIR__ . "/Pages"));
$routes = new RouteCollection();
$routes->add("article", new Route($plan->descriptor->path));
$controller = new PageController($plan, static fn() => new Article(), $responder, new UrlGenerator($routes, new RequestContext()));
$visit = static function (string $slug, ?string $token = null, bool $atom = true) use ($controller, $session, $stack): Response {
    $request = Request::create("/articles/{$slug}", $token === null ? "GET" : "POST", [
        "_action" => "advance", "_csrf" => $token,
    ]);
    $request->attributes->add(["_route" => "article", "slug" => $slug]);
    if ($atom) {
        $request->headers->set("X-Requested-With", "Atom");
    }
    $request->setSession($session);
    $stack->push($request);
    try {
        return $controller($request);
    } finally {
        $stack->pop();
    }
};
if (!preg_match('/name="_csrf" value="([^"]+)"/', $visit("first")->getContent(), $matches)) {
    throw new RuntimeException("Expected a CSRF token on the first article.");
}
$updated = $visit("first", $matches[1]);
if ($updated->headers->get("X-Atom-Uri") !== "/articles/second"
    || !str_contains($updated->getContent(), 'href="/articles/second"')
    || !str_contains($updated->getContent(), "second 1")
    || !str_contains($visit("second")->getContent(), "second 0")
    || !str_contains($visit("first")->getContent(), "first 0")) {
    throw new RuntimeException("Updated URI and state snapshot did not agree.");
}
$redirect = $visit("first", $matches[1], false);
if ($redirect->getStatusCode() !== 303 || $redirect->headers->get("Location") !== "/articles/second") {
    throw new RuntimeException("Expected a redirect to the updated article.");
}
if (!str_contains($visit("second")->getContent(), "second 1") || !str_contains($visit("second")->getContent(), "second 0")) {
    throw new RuntimeException("Expected a one-time snapshot after redirect.");
}
echo "Symfony path binding, state transfer and URL generation passed.\n";
