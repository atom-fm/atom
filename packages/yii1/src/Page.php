<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Components\FormCsrf;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageFlash;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use CAction;
use CHttpException;
use Yii;

abstract class Page extends CAction
{
    use PageFlash;

    /** Call from run() after assigning route parameters. */
    final protected function respond(string $view = "@page"): void
    {
        $request = Yii::app()->getRequest();
        $method = $request->getRequestType();
        if (!in_array($method, PageRequest::METHODS, true)) {
            throw new CHttpException(405, "Unsupported page request method.");
        }
        if ($method === "POST" && (!$request->getIsPostRequest() || !$request->enableCsrfValidation)) {
            throw new CHttpException(400, "Page actions require a CSRF-validated POST.");
        }

        $controller = $this->getController();
        $lifecycle = new PageLifecycle($this, $controller->getUniqueId() . "/" . $this->getId());
        $key = "atom.page." . $lifecycle->key;
        $session = Yii::app()->getSession();
        try {
            $result = $lifecycle->run(
                new PageRequest($method, $request->getPost("_action"), $_POST),
                $session->get($key),
                Redirect::class,
                function () use ($controller, $view, $request): string {
                    $this->restoreFlash(Yii::app()->getUser()->getFlash("atom.page.flash", ""));
                    $token = $request->getCsrfToken();
                    $data = [
                        "this" => $this,
                        "page" => $this,
                        "csrfToken" => $token,
                        "formCsrf" => new FormCsrf($request->csrfTokenName, $token),
                    ] + $this->viewData();
                    return $controller->render($view, $data, true);
                },
                static function (?string $state) use ($session, $key): void {
                    if ($state === null) {
                        $session->remove($key);
                    } else {
                        $session->add($key, $state);
                    }
                },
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
            );
        } catch (InvalidPageActionInputException) {
            throw new CHttpException(400, "Invalid page action.");
        }

        if ($result instanceof Redirect) {
            $request->redirect($result->url, false, $result->status);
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
