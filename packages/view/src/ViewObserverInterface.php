<?php

declare(strict_types=1);

namespace Atom\View;

interface ViewObserverInterface
{
    public function cacheLookup(string $path, bool $hit): void;

    public function templateRendered(string $path, float $ms): void;

    public function componentRendered(string $class, float $ms): void;
}
