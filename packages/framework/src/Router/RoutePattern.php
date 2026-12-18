<?php

declare(strict_types=1);

namespace Atom\Router;

/** @internal Compares route definitions without inventing sample parameter values. */
final readonly class RoutePattern
{
    public string $signature;
    public bool $dynamic;
    private int $length;
    private ?int $wildcard;

    /** @var array<int, string> Literal positions relative to the start or, after a wildcard, the end. */
    private array $literals;

    /** @var list<int> */
    private array $possiblyEmpty;

    public function __construct(public string $path)
    {
        $segments = RouteMatcher::splitPath($path);
        $this->length = count($segments);
        $wildcard = null;
        $literals = [];
        $possiblyEmpty = [];
        foreach ($segments as $index => $segment) {
            $parameter = Router::parseParameter($segment);
            if ($parameter === null) {
                $literals[$wildcard === null ? $index : $index - $this->length] = $segment;
            } elseif ($parameter["wildcard"]) {
                $wildcard = $index;
                $segments[$index] = "{_*}";
            } else {
                $segments[$index] = "{_}";
            }

            // Only interior segments can be empty. Ordinary parameters accept them.
            if ($index > 0 && $index < $this->length - 1 && ($segment === "" || $segments[$index] === "{_}")) {
                $possiblyEmpty[] = $index;
            }
        }

        $this->signature = implode("/", $segments);
        $this->dynamic = count($literals) !== $this->length;
        $this->wildcard = $wildcard;
        $this->literals = $literals;
        $this->possiblyEmpty = $possiblyEmpty;
    }

    public function covers(self $later): bool
    {
        if ($this->length > $later->length) {
            return false;
        }
        if ($this->wildcard === null && ($later->wildcard !== null || $this->length !== $later->length)) {
            return false;
        }

        // A wildcard cannot consume an empty segment, even when a later wildcard expands.
        if ($this->wildcard !== null) {
            $suffixLength = $this->length - $this->wildcard - 1;
            $prefixEnd = min($this->wildcard, $later->wildcard ?? $later->length);
            $suffixStart = max($later->length - $suffixLength, ($later->wildcard ?? -1) + 1);
            foreach ($later->possiblyEmpty as $index) {
                if ($index >= $prefixEnd && $index < $suffixStart) {
                    return false;
                }
            }
        }

        foreach ($this->literals as $position => $literal) {
            if ($position < 0 && $later->wildcard === null) {
                $position += $later->length;
            }
            if (($later->literals[$position] ?? null) !== $literal) {
                return false;
            }
        }

        return true;
    }
}
