<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Components\FormCsrf;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageParameters;
use Atom\Page\PageRequest;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Closure;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionClass;
use Yiisoft\Csrf\CsrfTokenInterface;
use Yiisoft\Session\SessionInterface;

final readonly class PageResponder
{
    public function __construct(
        private AtomView $view,
        private SessionInterface $session,
        private CsrfTokenInterface $csrf,
        private ResponseFactoryInterface $responses,
        private string $csrfParam = "_csrf",
    ) {}

    public function respond(
        ServerRequestInterface $request,
        ControllerPage $page,
        ?string $template = null,
        ?string $scope = null,
        ?PageParameters $parameters = null,
        ?Closure $onUri = null,
        ?string $snapshot = null,
    ): ResponseInterface {
        $method = $snapshot === null ? $request->getMethod() : "GET";
        if (!in_array($method, PageRequest::METHODS, true)) {
            return $this->responses->createResponse(405)->withHeader("Allow", "GET, HEAD, POST");
        }

        $lifecycle = new PageLifecycle($page, $scope, parameters: $parameters);
        $body = $method === "POST" ? (array) $request->getParsedBody() : [];

        try {
            return $lifecycle->respond(
                new PageRequest($method, $body["_action"] ?? null, $body),
                $snapshot,
                ResponseInterface::class,
                function (\Closure $finish) use ($template, $page): ResponseInterface {
                    $page->restoreFlash($this->session->get("atom.page.flash", ""));
                    $this->session->remove("atom.page.flash");
                    $token = $this->csrf->getValue();
                    $data = [
                        "this" => $page,
                        "page" => $page,
                        "csrfToken" => $token,
                        "formCsrf" => new FormCsrf($this->csrfParam, $token),
                    ] + $page->viewData();
                    if ($page instanceof Page && $template === null) {
                        return $this->view->renderPage($page, $data, $finish);
                    }
                    $template ??= (new ReflectionClass($page))->getShortName();
                    return $this->view->relativeTo($page)->render($template, $data, $page->status, $finish);
                },
                new PageStateManager(new StateSession($this->session->get(...), $this->session->set(...))),
                static function () use ($page): void {
                    if ($page->status === 200) {
                        $page->status = 422;
                    }
                },
                function (ActionResult $result) use ($request): ResponseInterface {
                    $location = $result->destination($request->getRequestTarget());
                    $this->session->set("atom.page.flash", $result->message);
                    return $this->responses->createResponse(303)->withHeader("Location", $location);
                },
                initialize: $page instanceof Page ? $page->init(...) : null,
                onUri: $onUri,
            );
        } catch (PageNotFoundException) {
            return $this->responses->createResponse(404);
        } catch (InvalidPageActionInputException) {
            return $this->responses->createResponse(400);
        }
    }

    /** @internal */
    public function navigate(
        ServerRequestInterface $request,
        Page $next,
        string $name,
        PageParameters $input,
        string $state,
        string $url,
    ): ResponseInterface {
        if ($request->getHeaderLine("X-Requested-With") !== "Atom") {
            $key = (new PageLifecycle($next, $name, parameters: $input))->key;
            $session = $this->session;
            $manager = new PageStateManager(new StateSession($session->get(...), $session->set(...)));
            $manager->redirect($key, $state);
            return $this->responses->createResponse(303)->withHeader("Location", $url);
        }

        $response = $this->respond($request, $next, scope: $name, parameters: $input, snapshot: $state);
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        return $response->withHeader("X-Atom-Uri", $url)->withHeader("Cache-Control", "no-store");
    }
}
