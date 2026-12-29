<?php

declare(strict_types=1);

namespace Atom\Yii1;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use CAction;
use CHttpException;
use Yii;

abstract class Page extends CAction
{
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
                new PageRequest($method, $request->getPost("_action")),
                $session->get($key),
                Redirect::class,
                function () use ($controller, $view, $request): string {
                    $data = ["page" => $this, "csrfToken" => $request->getCsrfToken()] + $this->viewData();
                    return $controller->render($view, $data, true);
                },
                static function (?string $state) use ($session, $key): void {
                    if ($state === null) {
                        $session->remove($key);
                    } else {
                        $session->add($key, $state);
                    }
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
