<?php

declare(strict_types=1);

namespace Atom\Di\Exception;

use RuntimeException;
use Throwable;

class DependencyResolutionException extends RuntimeException
{
    public readonly string $reason;

    /** @param list<string> $resolutionPath */
    public function __construct(
        string $message,
        ?Throwable $previous = null,
        public readonly array $resolutionPath = []
    ) {
        $this->reason = $message;
        if ($resolutionPath !== []) {
            $message .= " Resolution path: " . implode(" -> ", $resolutionPath) . ".";
        }
        parent::__construct($message, previous: $previous);
    }
}
