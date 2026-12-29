<?php

declare(strict_types=1);

namespace Atom\Slim;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

final readonly class PageResponder
{
    public function __construct(private AtomView $view) {}

    public function respond(ServerRequestInterface $request, ResponseInterface $response, Page $page): ResponseInterface
    {
        $method = $request->getMethod();
        if (!in_array($method, PageRequest::METHODS, true)) {
            return $response->withStatus(405)->withHeader("Allow", "GET, HEAD, POST");
        }

        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException("Unable to start the page session.");
        }
        $lifecycle = new PageLifecycle($page);
        $key = $lifecycle->key;
        $state = $_SESSION["atom"]["state"][$key] ?? null;
        $token = $_SESSION["atom"]["csrf"] ??= bin2hex(random_bytes(32));
        if ($method === "POST") {
            $body = (array) $request->getParsedBody();
            $submitted = $body["_csrf"] ?? null;
            if (!is_string($submitted) || !hash_equals($token, $submitted)) {
                $lifecycle->restore($state);
                $page->status = 403;
                return $this->view->renderPage($response, $page, $token)->withStatus($page->status);
            }
        }

        try {
            return $lifecycle->run(
                new PageRequest($method, $body["_action"] ?? null),
                $state,
                ResponseInterface::class,
                fn() => $this->view->renderPage($response, $page, $token)->withStatus($page->status),
                function (?string $state) use ($key): void {
                    if ($state === null) {
                        unset($_SESSION["atom"]["state"][$key]);
                    } else {
                        $_SESSION["atom"]["state"][$key] = $state;
                    }
                },
            );
        } catch (InvalidPageActionInputException) {
            return $response->withStatus(400);
        }
    }
}
