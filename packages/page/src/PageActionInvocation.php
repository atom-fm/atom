<?php

declare(strict_types=1);

namespace Atom\Page;

use ReflectionMethod;

final readonly class PageActionInvocation
{
    public function __construct(
        public object $target,
        public ReflectionMethod $method,
        public mixed $result
    ) {}
}
