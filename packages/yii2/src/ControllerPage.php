<?php

declare(strict_types=1);

namespace Atom\Yii2;

use yii\base\Action;
use yii\web\Response;

abstract class ControllerPage extends Action
{
    use RespondsToPageRequests;

    /** Call from run() after Yii has bound route parameters. */
    final protected function respond(?string $view = null): string|Response
    {
        return $this->renderPage($this->controller, $this->uniqueId, $view);
    }
}
