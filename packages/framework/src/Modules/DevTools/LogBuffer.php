<?php

declare(strict_types=1);

namespace Atom\Modules\DevTools;

use Atom\Modules\DiagnosticSanitizer;
use DateTimeImmutable;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/** @internal */
final class LogBuffer extends AbstractLogger
{
    public private(set) int $count = 0;
    public private(set) int $warnings = 0;
    public private(set) int $errors = 0;

    /** @var list<array{time: string, level: string, message: string, context: string}> */
    public private(set) array $entries = [];

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $level = is_string($level) ? strtolower($level) : "unknown";
        if (in_array($level, ["emergency", "alert", "critical", "error"], true)) {
            $this->errors++;
        } elseif ($level === "warning") {
            $this->warnings++;
        }
        if (++$this->count > 100) {
            return;
        }

        $time = (new DateTimeImmutable())->format("H:i:s.v");
        try {
            $text = (string) $message;
        } catch (Throwable) {
            $text = "[unavailable]";
        }
        $this->entries[] = [
            "time" => $time,
            "level" => substr($level, 0, 32),
            "message" => strlen($text) > 4096 ? substr($text, 0, 4096) . "…" : $text,
            "context" => $context === [] ? "" : json_encode(
                (new DiagnosticSanitizer())->sanitize($context),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ),
        ];
    }
}
