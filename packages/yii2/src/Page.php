<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Page\PageActionException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Atom\Page\PageParameters;
use Yii;
use yii\web\Controller;
use yii\web\Response;

abstract class Page
{
    use RespondsToPageRequests;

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

    /** Legacy named Yii view. */
    protected function view(): ?string
    {
        return null;
    }

    final public function url(array $overrides = []): string
    {
        $values = $this->parameters?->urlValues($this, $overrides)
            ?? throw new PageActionException("Page URL requires a matched route.");
        return Yii::$app->urlManager->createUrl([$this->scope] + $values);
    }

    /** @internal Called with validated request values. */
    final public function handlePage(
        Controller $controller,
        string $scope,
        ?PageParameters $parameters = null,
        ?string $snapshot = null,
    ): string|Response {
        $this->scope = $scope;
        $this->parameters = $parameters;
        return $this->renderPage($controller, $scope, null, $parameters, $snapshot);
    }

    private function navigate(Controller $controller, array $values, string $state): string|Response|null
    {
        $response = Yii::$app->response;
        if ($response->statusCode !== 200) {
            return null;
        }
        $plan = $this->parameters->route;
        $url = Yii::$app->urlManager->createUrl([$this->scope] + $values);
        /** @var self $next */
        $next = Yii::createObject(static::class);
        $parameters = $plan->parameters(
            $next,
            array_intersect_key($values, $plan->placeholders),
            array_diff_key($values, $plan->placeholders),
        );

        if (Yii::$app->request->headers->get("X-Requested-With") !== "Atom") {
            $key = (new PageLifecycle($next, $this->scope, parameters: $parameters))->key;
            $session = Yii::$app->session;
            $manager = new PageStateManager(new StateSession($session->get(...), $session->set(...)));
            $manager->redirect($key, $state);
            return $controller->redirect($url, 303);
        }

        $html = $next->handlePage($controller, $this->scope, $parameters, $state);
        $response->headers->set("X-Atom-Uri", $url);
        $response->headers->set("Cache-Control", "no-store");
        return $html;
    }

    protected function notFound(string $message = ""): never
    {
        throw new \yii\web\NotFoundHttpException($message);
    }
}
