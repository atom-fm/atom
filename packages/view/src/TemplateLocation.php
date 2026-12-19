<?php

declare(strict_types=1);

namespace Atom\View;

/** @internal */
final readonly class TemplateLocation
{
    public function __construct(public string $file, public int $line) {}
}
