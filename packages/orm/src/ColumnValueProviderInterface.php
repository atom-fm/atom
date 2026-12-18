<?php

declare(strict_types=1);

namespace Atom\Orm;

interface ColumnValueProviderInterface
{
    public function value(object $entity, ColumnMetadata $column): mixed;
}
