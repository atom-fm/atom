<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class PageRequest
{
    public const METHODS = ["GET", "HEAD", "POST"];

    public function __construct(public string $method, public mixed $action = null) {}

    public function isSupported(): bool
    {
        return in_array($this->method, self::METHODS, true);
    }
}
