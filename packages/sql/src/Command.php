<?php

declare(strict_types=1);

namespace Atom\Sql;

final readonly class Command
{
    /**
     * @param array<string, mixed> $parameters
     */
    public function __construct(
        public string $sql,
        public array $parameters = []
    ) {
    }

    /** @internal Give independently compiled queries disjoint bindings in a combined statement. */
    public function withParameterPrefix(string $prefix): self
    {
        if ($this->parameters === []) {
            return $this;
        }

        $names = [];
        $parameters = [];
        foreach ($this->parameters as $name => $value) {
            $renamed = ":" . $prefix . ltrim($name, ":");
            $names[":" . ltrim($name, ":")] = $renamed;
            $parameters[$renamed] = $value;
        }

        return new self(self::renamePlaceholders($this->sql, $names), $parameters);
    }

    /**
     * @internal
     * @param array<string, string> $names
     */
    public static function renamePlaceholders(string $sql, array $names): string
    {
        return preg_replace_callback(SqlText::PLACEHOLDER, static fn (array $match): string => $names[$match[0]] ?? $match[0], $sql)
            ?? throw new \RuntimeException("Could not scope query parameters.");
    }
}
