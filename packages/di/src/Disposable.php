<?php

declare(strict_types=1);

namespace Atom\Di;

interface Disposable
{
    public function dispose(): void;
}
