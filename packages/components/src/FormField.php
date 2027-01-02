<?php

declare(strict_types=1);

namespace Atom\Components;

use Attribute;

#[Attribute(Attribute::TARGET_PROPERTY)]
final readonly class FormField
{
    /** @param array<string, string|bool> $attributes */
    public function __construct(
        public string $component,
        public string $label,
        public array $attributes = [],
        public ?string $optionsFrom = null,
        public ?string $visibleWhen = null,
    ) {
    }
}
