<?php

declare(strict_types=1);

namespace Atom\Yii2;

use Atom\Page\InvalidPageActionInputException;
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
                new PageRequest($request->getMethod(), $request->post("_action")),
                $session->get($key),
                Response::class,
                function () use ($view, $request): string {
                    $data = $this->viewData() + ["page" => $this, "csrfToken" => $request->csrfToken];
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
