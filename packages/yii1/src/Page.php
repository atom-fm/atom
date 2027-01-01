<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Page\PageActionException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Atom\Page\PageParameters;
use Yii;

abstract class Page
{
    use RespondsToPageRequests;

    private PageController $controller;
    private string $scope;
    private ?PageParameters $parameters = null;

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
        $values = $this->parameters?->urlValues($this, $overrides)
            ?? throw new PageActionException("Page URL requires a matched route.");
        return Yii::app()->createUrl($this->scope, $values, "&");
    }

    /** @internal */
    final public function handlePage(PageController $controller, string $id, PageParameters $parameters): void
    {
        $this->send($this->renderPage($controller, $controller->getUniqueId() . "/" . $id, $parameters));
    }

    private function renderPage(PageController $controller, string $scope, PageParameters $parameters, ?string $state = null): string|Redirect
    {
        $this->controller = $controller;
        $this->scope = $scope;
        $this->parameters = $parameters;
        return $this->dispatchPage($controller, $scope, "@page", $parameters, $state);
    }

    private function navigate(array $values, string $state): string|Redirect|null
    {
        if (http_response_code() >= 400) {
            return null;
        }
        $url = $this->url();
        $plan = $this->parameters->route;
        $next = $this->controller->createPage($plan->descriptor->pageClass);
        $input = $plan->parameters(
            $next,
            array_intersect_key($values, $plan->placeholders),
            array_diff_key($values, $plan->placeholders),
        );
        if (($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") !== "Atom") {
            $key = (new PageLifecycle($next, $this->scope, parameters: $input))->key;
            $session = Yii::app()->getSession();
            $manager = new PageStateManager(new StateSession($session->get(...), $session->add(...)));
            $manager->redirect($key, $state);
            return new Redirect($url);
        }
        $html = $next->renderPage($this->controller, $this->scope, $input, $state);
        if (http_response_code() === 200) {
            header("X-Atom-Uri: " . $url);
            header("Cache-Control: no-store");
        }
        return $html;
    }

    protected function notFound(string $message = ""): never
    {
        throw new \CHttpException(404, $message);
    }
}
