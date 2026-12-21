<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/** @internal */
final class DevToolsLogger extends AbstractLogger
{
    public function __construct(
        private readonly DevToolsCapture $capture,
        private readonly ?LoggerInterface $logger
    ) {}

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->logger?->log($level, $message, $context);
        $this->capture->logs?->log($level, $message, $context);
    }
}
