<?php

declare(strict_types=1);

namespace Atom\Database\Orm;

/** Stateless column conversion; implementations must have a parameterless constructor. */
interface ColumnConverterInterface
{
    public function fromDatabase(mixed $value): mixed;
    public function toDatabase(mixed $value): mixed;
}
