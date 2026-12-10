<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class PageActionParser
{
    public function parse(string $expression): PageActionCall
    {
        $expression = trim($expression);
        if (!preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)*)(?:\((.*)\))?$/', $expression, $matches)) {
            throw new InvalidPageActionInputException(
                "Page action expression '{$expression}' is invalid. Expected syntax like 'save', 'delete(12, \"hard\")', or 'toast.close()'."
            );
        }

        $segments = explode(".", $matches[1]);
        $name = array_pop($segments) ?? "";

        return new PageActionCall($name, $this->parseArguments($matches[2] ?? ""), $segments);
    }

    /**
     * @return array<int, mixed>
     */
    private function parseArguments(string $source): array
    {
        $source = trim($source);
        if ($source === "") {
            return [];
        }

        $arguments = [];

        foreach ($this->argumentTokens($source) as $token) {
            $token = trim($token);
            if ($token === "") {
                throw new InvalidPageActionInputException("Page action arguments are invalid. Empty arguments are not supported.");
            }

            $arguments[] = $this->parseArgument($token);
        }

        return $arguments;
    }

    /**
     * @return string[]
     */
    private function argumentTokens(string $source): array
    {
        $tokens = [];
        $token = "";
        $quote = null;
        $escaped = false;
        $length = strlen($source);

        for ($index = 0; $index < $length; $index++) {
            $char = $source[$index];

            if ($escaped) {
                $token .= "\\" . $char;
                $escaped = false;
                continue;
            }

            if ($char === "\\") {
                $escaped = true;
                continue;
            }

            if ($quote !== null) {
                $token .= $char;
                if ($char === $quote) {
                    $quote = null;
                }
                continue;
            }

            if ($char === "'" || $char === '"') {
                $quote = $char;
                $token .= $char;
                continue;
            }

            if ($char === ",") {
                $tokens[] = $token;
                $token = "";
                continue;
            }

            $token .= $char;
        }

        if ($escaped || $quote !== null) {
            throw new InvalidPageActionInputException("Page action arguments are invalid. Quotes or escapes are not closed.");
        }

        $tokens[] = $token;

        return $tokens;
    }

    private function parseArgument(string $value): mixed
    {
        if (preg_match("/^'(.*)'$/s", $value, $matches)) {
            return stripcslashes($matches[1]);
        }

        if (preg_match('/^"(.*)"$/s', $value, $matches)) {
            return stripcslashes($matches[1]);
        }

        return match (strtolower($value)) {
            "true" => true,
            "false" => false,
            "null" => null,
            default => $this->parseNumber($value),
        };
    }

    private function parseNumber(string $value): mixed
    {
        if (filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }

        if (filter_var($value, FILTER_VALIDATE_FLOAT) !== false) {
            return (float) $value;
        }

        return $value;
    }
}
