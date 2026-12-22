<?php

declare(strict_types=1);

namespace Atom\Sql;

/** @internal Shared lexical rules for SQL fragments and identifiers. */
final class SqlText
{
    private const string QUOTED_OR_COMMENT = <<<'REGEX'
        (?:
            '(?:[^']|'')*' | "(?:[^"]|"")*" | `(?:[^`]|``)*` | \[(?:[^\]]|\]\])*\]
            | (?<delimiter>\$(?:[a-z_][a-z_0-9]*)?\$).*?\k<delimiter>
            | --[^\r\n]* | /\*.*?\*/
        )
        REGEX;

    public const string PLACEHOLDER = '~(?:' . self::QUOTED_OR_COMMENT . '|::)(*SKIP)(*F)|:[a-z_][a-z_0-9]*~isx';
    public const string IDENTIFIER = '~(?:' . self::QUOTED_OR_COMMENT
        . '|::?[a-z_][a-z_0-9]*)(*SKIP)(*F)|\b[a-z_][a-z_0-9]*(?:\.[a-z_][a-z_0-9]*)?\b~isx';

    /** @return array{string, ?string} */
    public static function splitAlias(string $value): array
    {
        $parts = preg_split('/\s+(?:AS\s+)?/i', trim($value), 2);
        return [$parts[0] ?? "", $parts[1] ?? null];
    }
}
