<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/** @internal */
final class DiagnosticLogger extends AbstractLogger
{
    public function __construct(
        private readonly DiagnosticCapture $capture,
        private readonly ?LoggerInterface $logger
    ) {}

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->logger?->log($level, $message, $context);
        $this->capture->current?->logs->log($level, $message, $context);
    }
}
