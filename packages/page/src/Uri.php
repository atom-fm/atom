<?php

declare(strict_types=1);

namespace Atom\Page;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class Uri
{
    public function __construct(public ?string $name = null) {}
}
