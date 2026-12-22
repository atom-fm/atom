<?php

declare(strict_types=1);

namespace Atom\Diagnostics;

use Atom\Modules\DiagnosticPath;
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

    /** @var list<array{time: string, timestamp: string, level: string, message: string, context: string}> */
    public private(set) array $entries = [];

    /** @var list<array{type: string, file: string, line: int, error_id: ?string}> */
    public private(set) array $exceptions = [];

    public function exception(Throwable $error, ?string $errorId = null): void
    {
        if (count($this->exceptions) >= 20) {
            return;
        }
        $this->exceptions[] = [
            "type" => str_contains($error::class, "\0") ? "[anonymous]" : $error::class,
            "file" => basename(DiagnosticPath::normalize($error->getFile())),
            "line" => $error->getLine(),
            "error_id" => $errorId,
        ];
    }

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if (($context["exception"] ?? null) instanceof Throwable) {
            $this->exception($context["exception"], is_string($context["error_id"] ?? null) ? $context["error_id"] : null);
            // Error pages forward the concrete URL to the application's own logger.
            unset($context["path"], $context["client_ip"]);
        }
        $level = is_string($level) ? strtolower($level) : "unknown";
        if (in_array($level, ["emergency", "alert", "critical", "error"], true)) {
            $this->errors++;
        } elseif ($level === "warning") {
            $this->warnings++;
        }
        if (++$this->count > 100) {
            return;
        }

        $time = new DateTimeImmutable();
        try {
            $text = (string) $message;
        } catch (Throwable) {
            $text = "[unavailable]";
        }
        $this->entries[] = [
            "time" => $time->format("H:i:s.v"),
            "timestamp" => $time->format("Y-m-d\TH:i:s.vP"),
            "level" => substr($level, 0, 32),
            "message" => strlen($text) > 4096 ? substr($text, 0, 4096) . "…" : $text,
            "context" => $context === [] ? "" : json_encode(
                (new DiagnosticSanitizer())->sanitize($context),
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            ),
        ];
    }
}
