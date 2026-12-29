<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Components\FormCsrf;
use Atom\Page\ActionResult;
use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageFlash;
use Atom\Page\PageLifecycle;
use Atom\Page\PageRequest;
use ReflectionClass;
use Yii;
use yii\base\Action;
use yii\web\BadRequestHttpException;
use yii\web\MethodNotAllowedHttpException;
use yii\web\Response;

abstract class Page extends Action
{
    use PageFlash;

    /** Call from run() after Yii has bound route parameters. */
    final protected function respond(?string $view = null): string|Response
    {
        $request = Yii::$app->request;
        if (!in_array($request->getMethod(), PageRequest::METHODS, true)) {
            throw new MethodNotAllowedHttpException();
        }

        $lifecycle = new PageLifecycle($this, $this->uniqueId);
        $key = "atom.page." . $lifecycle->key;
        $session = Yii::$app->session;

        try {
            return $lifecycle->run(
                new PageRequest($request->getMethod(), $request->post("_action"), $request->post()),
                $session->get($key),
                Response::class,
                function () use ($view, $request): string {
                    $this->restoreFlash(Yii::$app->session->getFlash("atom.page.flash", "", true));
                    $data = [
                        "this" => $this,
                        "page" => $this,
                        "csrfToken" => $request->csrfToken,
                        "formCsrf" => new FormCsrf($request->csrfParam, $request->csrfToken),
                    ] + $this->viewData();
                    if ($view === null) {
                        $file = (new ReflectionClass($this))->getFileName();
                        $template = substr($file, 0, -4) . ".atom.html";
                        return $this->controller->renderContent($this->controller->renderFile($template, $data));
                    } else {
                        return $this->controller->render($view, $data);
                    }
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
                function (ActionResult $result) use ($request, $session): Response {
                    $location = $result->destination($request->url);
                    $session->setFlash("atom.page.flash", $result->message);
                    return $this->controller->redirect($location, 303);
                },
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
