<?php

declare(strict_types=1);

namespace Atom\Page;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class FromQuery
{
    public function __construct(public ?string $name = null) {}
}
