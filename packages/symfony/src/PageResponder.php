<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageParameters;
use Atom\Page\PageRequest;
use Closure;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class PageResponder
{
    public function __construct(private AtomView $view, private CsrfTokenManagerInterface $csrf) {}

    public function __invoke(ViewEvent $event): void
    {
        $page = $event->getControllerResult();
        if (!$page instanceof ControllerPage) {
            return;
        }

        $event->setResponse($this->respond($event->getRequest(), $page));
    }

    public function respond(
        Request $request,
        ControllerPage $page,
        ?string $scope = null,
        ?PageParameters $parameters = null,
        ?Closure $onUri = null,
        ?string $snapshot = null,
    ): Response {
        $allowed = PageRequest::METHODS;
        if (!in_array($request->getMethod(), $allowed, true)) {
            throw new MethodNotAllowedHttpException($allowed);
        }

        $lifecycle = new PageLifecycle($page, $scope, parameters: $parameters);
        $key = "atom.page." . $lifecycle->key;
        $session = $request->getSession();
        $body = [];
        if ($snapshot === null && $request->isMethod("POST")) {
            $body = $request->request->all();
            $token = $body["_csrf"] ?? null;
            if (!is_string($token) || !$this->csrf->isTokenValid(new CsrfToken($key, $token))) {
                throw new AccessDeniedHttpException("Invalid form token.");
            }
        }

        try {
            $response = $lifecycle->run(
                new PageRequest($snapshot !== null ? "GET" : $request->getMethod(), $body["_action"] ?? null, $body),
                $snapshot ?? $session->get($key),
                Response::class,
                function () use ($page, $session, $key): Response {
                    $page->restoreFlash($session->getFlashBag()->get("atom.page.flash")[0] ?? "");
                    return $this->view->renderPage($page, $this->csrf->getToken($key)->getValue());
                },
                function (?string $state) use ($session, $key): void {
                    if ($state === null) {
                        $session->remove($key);
                    } else {
                        $session->set($key, $state);
                    }
                },
                static function () use ($page): void {
                    if ($page->status === 200) {
                        $page->status = 422;
                    }
                },
                static function (ActionResult $result) use ($request, $session): Response {
                    $location = $result->destination($request->getRequestUri());
                    $session->getFlashBag()->set("atom.page.flash", [$result->message]);
                    return new RedirectResponse($location, 303);
                },
                initialize: $page instanceof Page ? $page->init(...) : null,
                onUri: $onUri,
            );
        } catch (InvalidPageActionInputException $error) {
            throw new BadRequestHttpException("Invalid page action.", $error);
        }
        return $response;
    }
}
