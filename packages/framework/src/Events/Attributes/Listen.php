<?php

declare(strict_types=1);

namespace Atom\Events\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final class Listen
{
}
