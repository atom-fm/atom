<?php

declare(strict_types=1);

namespace Atom\Console;

use InvalidArgumentException;

/** @internal */
final class ConsoleTable
{
    /**
     * @param non-empty-list<string> $headers
     * @param iterable<list<string|int|float|null>> $rows
     */
    public static function write(ConsoleOutput $output, array $headers, iterable $rows): void
    {
        $lines = [$headers];
        $widths = array_map(self::width(...), $headers);

        foreach ($rows as $row) {
            if (count($row) !== count($headers)) {
                throw new InvalidArgumentException("Each table row must match the number of headers.");
            }

            $cells = [];
            foreach ($row as $column => $value) {
                $cell = str_replace(["\r", "\n", "\t"], " ", (string) $value);
                $cells[] = $cell;
                $widths[$column] = max($widths[$column], self::width($cell));
            }
            $lines[] = $cells;
        }

        $last = count($headers) - 1;
        foreach ($lines as $cells) {
            foreach ($cells as $column => $cell) {
                if ($column !== $last) {
                    $cells[$column] .= str_repeat(" ", $widths[$column] - self::width($cell));
                }
            }
            $output->line(rtrim(implode("  ", $cells)));
        }
    }

    private static function width(string $cell): int
    {
        return function_exists("mb_strwidth") ? mb_strwidth($cell, "UTF-8") : strlen($cell);
    }
}
