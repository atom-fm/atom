<?php

declare(strict_types=1);

namespace Atom\Events;

use Atom\Application;
use LogicException;

final class Event
{
    public static function dispatch(object $event): void
    {
        $app = Application::$app ?? throw new LogicException("Event dispatch requires an initialized application.");
        $app->getEventDispatcher()->dispatch($event);
    }
}
