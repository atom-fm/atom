<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Components\FormCsrf;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageFlash;
use Atom\Page\PageLifecycle;
use Atom\Page\PageParameters;
use Atom\Page\PageRequest;
use Atom\Page\PageViewLocator;
use Closure;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;

abstract class Page implements Responsable
{
    use PageFlash;

    public const ?string TEMPLATE = null;
    public int $status = 200;

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        return [];
    }

    final public function toResponse($request): HttpResponse
    {
        return $this->respond($request);
    }

    final protected function respond(
        Request $request,
        ?string $scope = null,
        ?PageParameters $parameters = null,
        ?string $snapshot = null,
        ?Closure $onUri = null,
    ): HttpResponse {
        $allowed = PageRequest::METHODS;
        if (!in_array($request->getMethod(), $allowed, true)) {
            throw new MethodNotAllowedHttpException($allowed);
        }

        $lifecycle = new PageLifecycle($this, $scope, parameters: $parameters);
        $key = "atom.page." . $lifecycle->key;
        $session = $request->session();

        $body = $request->request->all();
        try {
            return $lifecycle->run(
                $snapshot === null ? new PageRequest($request->getMethod(), $body["_action"] ?? null, $body)
                    : new PageRequest("GET"),
                $snapshot ?? $session->get($key),
                HttpResponse::class,
                function () use ($session): HttpResponse {
                    $this->restoreFlash($session->pull("atom.page.flash", ""));
                    $token = $session->token();
                    $data = [
                        "this" => $this,
                        "page" => $this,
                        "csrfToken" => $token,
                        "formCsrf" => new FormCsrf("_token", $token),
                    ] + $this->viewData();
                    if ($this instanceof RoutedPage) {
                        $file = (new PageViewLocator())->locate($this, config("atom.template_directory"));
                        $view = view()->file($file, $data);
                    } elseif (static::TEMPLATE === null) {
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
                function (): void {
                    if ($this->status === 200) {
                        $this->status = 422;
                    }
                },
                static function (ActionResult $result) use ($request, $session): HttpResponse {
                    $location = $result->destination($request->getRequestUri());
                    $session->flash("atom.page.flash", $result->message);
                    return new RedirectResponse($location, 303);
                },
                initialize: $this instanceof RoutedPage ? $this->init(...) : null,
                onUri: $onUri,
            );
        } catch (InvalidPageActionInputException $error) {
            throw new BadRequestHttpException("Invalid page action.", $error);
        }
    }
}
