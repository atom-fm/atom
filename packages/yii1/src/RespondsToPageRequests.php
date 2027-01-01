<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Components\FormCsrf;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageFlash;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use Atom\Page\PageStateManager;
use Atom\Page\StateSession;
use Atom\Page\PageParameters;
use Atom\Page\PageViewLocator;
use CController;
use CHttpException;
use Yii;

trait RespondsToPageRequests
{
    use PageFlash;

    private function dispatchPage(
        CController $controller,
        string $scope,
        string $view,
        ?PageParameters $parameters = null,
        ?string $snapshot = null,
    ): string|Redirect {
        $request = Yii::app()->getRequest();
        $method = $snapshot === null ? $request->getRequestType() : "GET";
        if (!in_array($method, PageRequest::METHODS, true)) {
            throw new CHttpException(405, "Unsupported page request method.");
        }
        if ($method === "POST" && (!$request->getIsPostRequest() || !$request->enableCsrfValidation)) {
            throw new CHttpException(400, "Page actions require a CSRF-validated POST.");
        }

        $lifecycle = new PageLifecycle($this, $scope, parameters: $parameters);
        $session = Yii::app()->getSession();
        try {
            return $lifecycle->respond(
                new PageRequest($method, $request->getPost("_action"), $_POST),
                $snapshot,
                Redirect::class,
                function (\Closure $finish) use ($controller, $view, $request): string {
                    $this->restoreFlash(Yii::app()->getUser()->getFlash("atom.page.flash", ""));
                    $token = $request->getCsrfToken();
                    $data = [
                        "this" => $this,
                        "page" => $this,
                        "csrfToken" => $token,
                        "formCsrf" => new FormCsrf($request->csrfTokenName, $token),
                    ] + $this->viewData();
                    if ($this instanceof Page) {
                        $title = $this->pageTitle();
                        if ($title !== null) {
                            $controller->pageTitle = $title;
                        }
                        $view = (new PageViewLocator())->locate($this, $controller->templateDirectory);
                    }
                    return $finish($controller->render($view, $data, true));
                },
                new PageStateManager(new StateSession($session->get(...), $session->add(...))),
                static function (): void {
                    if (http_response_code() === 200) {
                        http_response_code(422);
                    }
                },
                static function (ActionResult $result) use ($request): Redirect {
                    $location = $result->destination($request->getRequestUri());
                    Yii::app()->getUser()->setFlash("atom.page.flash", $result->message);
                    return new Redirect($location);
                },
                initialize: $this instanceof Page ? $this->init(...) : null,
                onUri: $this instanceof Page ? $this->navigate(...) : null,
            );
        } catch (InvalidPageActionInputException) {
            throw new CHttpException(400, "Invalid page action.");
        }
    }

    private function send(string|Redirect $result): void
    {
        if ($result instanceof Redirect) {
            Yii::app()->request->redirect($result->url, false, $result->status);
            return;
        }
        echo $result;
    }

    /** @return array<string, mixed> */
    protected function viewData(): array
    {
        return [];
    }
}
