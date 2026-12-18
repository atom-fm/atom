<?php

declare(strict_types=1);

namespace Atom\Logging;

use Closure;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stringable;

final class Log
{
    /** @var (Closure(): ?LoggerInterface)|null */
    private static ?Closure $resolver = null;

    /**
     * @internal
     * @param (Closure(): ?LoggerInterface)|null $resolver
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function info(string|Stringable $message, array $context = []): void
    {
        self::logger()->info($message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function error(string|Stringable $message, array $context = []): void
    {
        self::logger()->error($message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public static function log(string $level, string|Stringable $message, array $context = []): void
    {
        self::logger()->log($level, $message, $context);
    }

    private static function logger(): LoggerInterface
    {
        return self::$resolver?->__invoke() ?? new NullLogger();
    }
}
