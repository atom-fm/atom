<?php

declare(strict_types=1);

namespace Atom\Sql;

/** Apply an aggregate after the source query has selected its result rows. */
final readonly class AggregateQuery implements SqlQueryInterface
{
    public function __construct(public SelectQuery $source, public SelectExpression $aggregate)
    {
    }
}
