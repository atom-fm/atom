<?php

declare(strict_types=1);

namespace Atom\Sql;

/** @internal */
trait HasWhere
{
    private WhereGroup $where;

    public function __clone()
    {
        $this->where = clone $this->where;
    }

    public function where(string $column, mixed $value): self
    {
        $this->where->where($column, $value);
        return $this;
    }

    public function orWhere(string $column, mixed $value): self
    {
        $this->where->orWhere($column, $value);
        return $this;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function whereExp(string $expression, array $parameters = []): self
    {
        $this->where->whereExp($expression, $parameters);
        return $this;
    }

    public function getWhere(): WhereGroup
    {
        return $this->where;
    }
}
