<?php

declare(strict_types=1);

namespace Atom\Components;

/** @internal */
final class LayoutClasses
{
    public static function gap(string $gap, bool $allowExtraSmall = true): string
    {
        return match ($gap) {
            "xs" => $allowExtraSmall ? "gap-1" : "gap-3",
            "sm" => "gap-2",
            "lg" => "gap-4",
            default => "gap-3",
        };
    }

    /** @return list<string> */
    public static function flow(string $gap, string $align, string $justify): array
    {
        return [
            self::gap($gap),
            match ($align) {
                "start" => "align-items-start",
                "center" => "align-items-center",
                "end" => "align-items-end",
                default => "",
            },
            match ($justify) {
                "between" => "justify-content-between",
                "end" => "justify-content-end",
                default => "",
            },
        ];
    }
}
