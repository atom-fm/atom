<?php

declare(strict_types=1);

namespace Atom\Logging;

use DateTimeImmutable;
use JsonException;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;
use RuntimeException;
use Stringable;
use Throwable;

final readonly class FileLogger implements LoggerInterface
{
    use LoggerTrait;

    public function __construct(private string $path)
    {
    }

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if (!in_array($level, [
            LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR,
            LogLevel::WARNING, LogLevel::NOTICE, LogLevel::INFO, LogLevel::DEBUG,
        ], true)) {
            throw new InvalidArgumentException("Unknown log level.");
        }

        $directory = dirname($this->path);
        if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new RuntimeException("Cannot create log directory '{$directory}'.");
        }

        $line = sprintf(
            "[%s] %s: %s%s%s",
            (new DateTimeImmutable())->format("Y-m-d H:i:s"),
            strtoupper($level),
            $message,
            $context === [] ? "" : " " . $this->encodeContext($context),
            PHP_EOL
        );

        if (file_put_contents($this->path, $line, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException("Cannot write log file '{$this->path}'.");
        }
    }

    /**
     * @param array<string, mixed> $context
     */
    private function encodeContext(array $context): string
    {
        try {
            return json_encode($this->normalize($context), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return '{"context":"unserializable"}';
        }
    }

    private function normalize(mixed $value, int $depth = 0): mixed
    {
        if ($depth > 32) {
            throw new JsonException("Log context exceeds the maximum depth.");
        }

        if ($value instanceof Throwable) {
            return [
                "type" => $value::class,
                "message" => $value->getMessage(),
                "file" => $value->getFile(),
                "line" => $value->getLine(),
            ];
        }

        if (is_array($value)) {
            return array_map(fn(mixed $item): mixed => $this->normalize($item, $depth + 1), $value);
        }

        if (is_object($value)) {
            return $value::class;
        }

        return $value;
    }
}
