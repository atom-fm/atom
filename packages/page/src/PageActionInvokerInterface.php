<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionMethod;

interface PageActionInvokerInterface
{
    public function invoke(object $target, ReflectionMethod $method, PageActionCall $call): mixed;
}
