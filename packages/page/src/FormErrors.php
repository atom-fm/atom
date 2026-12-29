<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class FormErrors
{
    /** @param array<string, list<string>> $messages */
    public function __construct(private array $messages = []) {}

    public function has(string $field): bool
    {
        return $this->first($field) !== null;
    }

    public function first(string $field): ?string
    {
        return $this->messages[$field][0] ?? null;
    }

    public function failed(): bool
    {
        return $this->messages !== [];
    }
}
