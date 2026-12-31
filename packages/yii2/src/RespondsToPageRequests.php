<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Components\FormCsrf;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageFlash;
use Atom\Page\PageLifecycle;
use Atom\Page\PageParameters;
use Atom\Page\PageRequest;
use Atom\Page\PageViewLocator;
use Yii;
use yii\base\Controller;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;

/** @internal */
trait RespondsToPageRequests
{
    use PageFlash;

    final protected function renderPage(
        Controller $controller,
        string $scope,
        ?string $view,
        ?PageParameters $parameters = null,
        ?string $snapshot = null,
    ): string|Response
    {
        $request = Yii::$app->request;
        if (!in_array($request->getMethod(), PageRequest::METHODS, true)) {
            throw new MethodNotAllowedHttpException();
        }

        $lifecycle = new PageLifecycle($this, $scope, parameters: $parameters);
        $key = "atom.page." . $lifecycle->key;
        $session = Yii::$app->session;

        try {
            return $lifecycle->run(
                $snapshot !== null
                    ? new PageRequest("GET")
                    : new PageRequest($request->getMethod(), $request->post("_action"), $request->post()),
                $snapshot ?? $session->get($key),
                Response::class,
                function () use ($view, $request, $controller): string {
                    $this->restoreFlash(Yii::$app->session->getFlash("atom.page.flash", "", true));
                    $data = [
                        "this" => $this,
                        "page" => $this,
                        "csrfToken" => $request->csrfToken,
                        "formCsrf" => new FormCsrf($request->csrfParam, $request->csrfToken),
                    ] + $this->viewData();
                    if ($this instanceof Page) {
                        $title = $this->pageTitle();
                        if ($title !== null) {
                            $controller->view->title = $title;
                        }
                        $view = $this->view();
                    }
                    if ($view !== null) {
                        return $controller->render($view, $data);
                    }
                    $directory = $controller instanceof PageController ? $controller->templateDirectory : null;
                    $template = (new PageViewLocator())->locate($this, $directory);
                    return $controller->renderContent($controller->renderFile($template, $data));
                },
                function (?string $state) use ($session, $key): void {
                    if ($state === null) {
                        $session->remove($key);
                    } else {
                        $session->set($key, $state);
                    }
                },
                static function (): void {
                    if (Yii::$app->response->statusCode === 200) {
                        Yii::$app->response->statusCode = 422;
                    }
                },
                function (ActionResult $result) use ($request, $session, $controller): Response {
                    $location = $result->destination($request->url);
                    $session->setFlash("atom.page.flash", $result->message);
                    return $controller->redirect($location, 303);
                },
                initialize: $this instanceof Page ? $this->init(...) : null,
                onUri: $this instanceof Page
                    ? fn(array $values, string $state) => $this->navigate($controller, $values, $state)
                    : null,
            );
        } catch (InvalidPageActionInputException $error) {
            throw new BadRequestHttpException("Invalid page action.", 0, $error);
        }
    }

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        return [];
    }
}
