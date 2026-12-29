<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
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
        if (!$page instanceof Page) {
            return;
        }

        $request = $event->getRequest();
        $allowed = PageRequest::METHODS;
        if (!in_array($request->getMethod(), $allowed, true)) {
            throw new MethodNotAllowedHttpException($allowed);
        }

        $lifecycle = new PageLifecycle($page);
        $key = "atom.page." . $lifecycle->key;
        $session = $request->getSession();
        if ($request->isMethod("POST")) {
            $body = $request->request->all();
            $token = $body["_csrf"] ?? null;
            if (!is_string($token) || !$this->csrf->isTokenValid(new CsrfToken($key, $token))) {
                throw new AccessDeniedHttpException("Invalid form token.");
            }
        }

        try {
            $response = $lifecycle->run(
                new PageRequest($request->getMethod(), $body["_action"] ?? null),
                $session->get($key),
                Response::class,
                fn() => $this->view->renderPage($page, $this->csrf->getToken($key)->getValue()),
                function (?string $state) use ($session, $key): void {
                    if ($state === null) {
                        $session->remove($key);
                    } else {
                        $session->set($key, $state);
                    }
                },
            );
        } catch (InvalidPageActionInputException $error) {
            throw new BadRequestHttpException("Invalid page action.", $error);
        }
        $event->setResponse($response);
    }
}
