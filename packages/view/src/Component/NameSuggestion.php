<?php

declare(strict_types=1);

namespace Atom\View\Component;

/** @internal */
final class NameSuggestion
{
    /** @param list<string> $names */
    public static function for(string $input, array $names): string
    {
        $best = null;
        $limit = min(3, max(1, intdiv(strlen($input), 3)));
        foreach ($names as $name) {
            if (abs(strlen($name) - strlen($input)) > $limit) {
                continue;
            }
            $distance = levenshtein(strtolower($input), strtolower($name));
            if ($distance <= $limit) {
                $best = $name;
                $limit = $distance - 1;
            }
        }
        return $best === null ? "" : "Did you mean '{$best}'? ";
    }
}
