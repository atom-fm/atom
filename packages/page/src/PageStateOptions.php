<?php

declare(strict_types=1);

namespace Atom\Page;

use InvalidArgumentException;
use RuntimeException;

final readonly class PageStateOptions
{
    public function __construct(
        public string $store = "page",
        public bool $encrypt = false,
        #[\SensitiveParameter] public ?string $key = null,
        public int $historyCount = SessionPageStateStore::DEFAULT_COUNT,
        public int $historyBytes = SessionPageStateStore::DEFAULT_BYTES,
    ) {
        if (!in_array($store, ["page", "session"], true)) {
            throw new InvalidArgumentException("Expected ATOM_STATE_STORE=page|session.");
        }
    }

    public static function fromEnvironment(): self
    {
        $encrypt = self::env("ATOM_STATE_ENCRYPT") ?? "0";
        if (!in_array($encrypt, ["0", "1"], true)) {
            throw new InvalidArgumentException("Expected ATOM_STATE_ENCRYPT=0|1.");
        }
        return new self(
            self::env("ATOM_STATE_STORE") ?? "page",
            $encrypt === "1",
            self::env("ATOM_STATE_KEY"),
            self::limit("ATOM_STATE_HISTORY_COUNT", SessionPageStateStore::DEFAULT_COUNT),
            self::limit("ATOM_STATE_HISTORY_BYTES", SessionPageStateStore::DEFAULT_BYTES),
        );
    }

    private static function env(string $name): ?string
    {
        $value = getenv($name);
        return $value === false ? ($_ENV[$name] ?? $_SERVER[$name] ?? null) : $value;
    }

    private static function limit(string $name, int $default): int
    {
        $value = self::env($name);
        if ($value === null) return $default;
        $limit = filter_var($value, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        if ($limit === false) throw new RuntimeException("$name must be a positive integer.");
        return $limit;
    }
}
