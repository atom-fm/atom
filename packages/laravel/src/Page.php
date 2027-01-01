<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Page\PageActionException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Atom\Page\PageParameters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

abstract class Page extends ControllerPage
{
    private PageParameters $parameters;
    private string $routeName;

    public function init(): void {}

    public function pageTitle(): ?string
    {
        return $this->title ?? $this->parameters->route->descriptor->title ?? null;
    }

    public function template(): ?string
    {
        return null;
    }

    final public function url(array $overrides = []): string
    {
        if (!isset($this->parameters)) {
            throw new PageActionException("Page URL requires a matched route.");
        }
        return route($this->routeName, $this->parameters->urlValues($this, $overrides), false);
    }

    /** @internal */
    final public function handlePage(
        Request $request,
        string $name,
        PageParameters $parameters,
        ?string $snapshot = null,
    ): Response {
        $this->routeName = $name;
        $this->parameters = $parameters;
        return $this->respond($request, $name, $parameters, $snapshot,
            fn(array $values, string $state) => $this->navigate($request, $values, $state));
    }

    private function navigate(Request $request, array $values, string $state): ?Response
    {
        if ($this->status !== 200) {
            return null;
        }
        $url = route($this->routeName, $values, false);
        $plan = $this->parameters->route;
        $next = app()->make(static::class);
        $input = $plan->parameters(
            $next,
            array_intersect_key($values, $plan->placeholders),
            array_diff_key($values, $plan->placeholders),
        );
        if ($request->headers->get("X-Requested-With") !== "Atom") {
            $key = (new PageLifecycle($next, $this->routeName, parameters: $input))->key;
            $session = $request->session();
            $manager = new PageStateManager(new StateSession($session->get(...), $session->put(...)));
            $manager->redirect($key, $state);
            return new RedirectResponse($url, 303);
        }

        $response = $next->handlePage($request, $this->routeName, $input, $state);
        if ($response->isSuccessful()) {
            $response->headers->set("X-Atom-Uri", $url);
            $response->headers->set("Cache-Control", "no-store");
        }
        return $response;
    }

    protected function notFound(string $message = ""): never
    {
        throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException($message);
    }
}
