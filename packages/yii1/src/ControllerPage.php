<?php

declare(strict_types=1);

namespace Atom\Yii1;

use CAction;

abstract class ControllerPage extends CAction
{
    use RespondsToPageRequests;

    /** Call from run() after assigning route parameters. */
    final protected function respond(string $view = "@page"): void
    {
        $controller = $this->getController();
        $this->send($this->dispatchPage($controller, $controller->getUniqueId() . "/" . $this->getId(), $view));
    }
}
