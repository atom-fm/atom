<?php

declare(strict_types=1);

namespace Atom\Orm\Provider;

use Atom\Orm\ColumnMetadata;
use Atom\Orm\UpdateValueProviderInterface;
use DateTimeImmutable;

final class NowProvider implements UpdateValueProviderInterface
{
    public function value(?object $entity, ColumnMetadata $column): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }

    public function databaseValue(ColumnMetadata $column): string
    {
        return $this->value(null, $column)->format("Y-m-d H:i:s");
    }
}
