<?php

declare(strict_types=1);

namespace Atom\Yii3;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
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
    ) {}

    public function respond(ServerRequestInterface $request, Page $page, ?string $template = null): ResponseInterface
    {
        $method = $request->getMethod();
        if (!in_array($method, PageRequest::METHODS, true)) {
            return $this->responses->createResponse(405)->withHeader("Allow", "GET, HEAD, POST");
        }

        $lifecycle = new PageLifecycle($page);
        $key = "atom.page." . $lifecycle->key;
        $body = (array) $request->getParsedBody();

        try {
            return $lifecycle->run(
                new PageRequest($method, $body["_action"] ?? null),
                $this->session->get($key),
                ResponseInterface::class,
                function () use ($template, $page): ResponseInterface {
                    $template ??= (new ReflectionClass($page))->getShortName();
                    $data = $page->viewData() + ["page" => $page, "csrfToken" => $this->csrf->getValue()];
                    return $this->view->relativeTo($page)->render($template, $data, $page->status);
                },
                function (?string $state) use ($key): void {
                    if ($state === null) {
                        $this->session->remove($key);
                    } else {
                        $this->session->set($key, $state);
                    }
                },
            );
        } catch (InvalidPageActionInputException) {
            return $this->responses->createResponse(400);
        }
    }
}
