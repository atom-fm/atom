<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

abstract class Page implements Responsable
{
    public const ?string TEMPLATE = null;
    public int $status = 200;

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        return [];
    }

    final public function toResponse($request): HttpResponse
    {
        $allowed = PageRequest::METHODS;
        if (!in_array($request->getMethod(), $allowed, true)) {
            throw new MethodNotAllowedHttpException($allowed);
        }

        $lifecycle = new PageLifecycle($this);
        $key = "atom.page." . $lifecycle->key;
        $session = $request->session();

        try {
            return $lifecycle->run(
                new PageRequest($request->getMethod(), $request->request->all()["_action"] ?? null),
                $session->get($key),
                HttpResponse::class,
                function () use ($session): HttpResponse {
                    $data = ["page" => $this, "csrfToken" => $session->token()] + $this->viewData();
                    if (static::TEMPLATE === null) {
                        $type = new ReflectionClass($this);
                        $file = dirname($type->getFileName()) . "/" . $type->getShortName() . ".atom.html";
                        $view = view()->file($file, $data);
                    } else {
                        $view = view(static::TEMPLATE, $data);
                    }
                    return new Response($view, $this->status);
                },
                function (?string $state) use ($session, $key): void {
                    if ($state === null) {
                        $session->forget($key);
                    } else {
                        $session->put($key, $state);
                    }
                },
            );
        } catch (InvalidPageActionInputException $error) {
            throw new BadRequestHttpException("Invalid page action.", $error);
        }
    }
}
