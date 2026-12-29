<?php

declare(strict_types=1);

namespace Atom\Page;

use InvalidArgumentException;

/** Successful save outcome returned by a Page or form action. */
final readonly class ActionResult
{
    private function __construct(public string $message, public ?string $location)
    {
        if ($location !== null) {
            self::validateLocation($location);
        }
    }

    private static function validateLocation(string $location): void
    {
        if (!str_starts_with($location, "/") || str_starts_with($location, "//")
            || str_contains($location, "\\") || preg_match('/[\x00-\x20\x7f]/', $location) !== 0) {
            throw new InvalidArgumentException("An action result location must be a local URL starting with '/'.");
        }
    }

    public function destination(string $currentUri): string
    {
        if ($this->location !== null) {
            return $this->location;
        }
        self::validateLocation($currentUri);
        return $currentUri;
    }

    public static function saved(string $message = "", ?string $location = null): self
    {
        return new self($message, $location);
    }
}
