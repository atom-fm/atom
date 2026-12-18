<?php

declare(strict_types=1);

namespace Atom\Sql;

final readonly class Table
{
    private function __construct(public string $name, public ?string $alias = null)
    {
    }

    public static function from(string $value): self
    {
        return new self(...SqlText::splitAlias($value));
    }
}
