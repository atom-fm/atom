<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class PageRequest
{
    public const METHODS = ["GET", "HEAD", "POST"];

    /** @param array<string, mixed> $body */
    public function __construct(
        public string $method,
        public mixed $action = null,
        public array $body = [],
    ) {}

    public function isSupported(): bool
    {
        return in_array($this->method, self::METHODS, true);
    }
}
