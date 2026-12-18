<?php

declare(strict_types=1);

namespace Atom\Sql;

final class DeleteQuery implements SqlQueryInterface
{
    use HasWhere;

    private ?Table $table = null;
    private ?int $limit = null;

    public function __construct()
    {
        $this->where = new WhereGroup();
    }

    public function from(string $table): self
    {
        $this->table = Table::from($table);
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limit = $limit;
        return $this;
    }

    public function getTable(): ?Table
    {
        return $this->table;
    }

    public function getLimit(): ?int
    {
        return $this->limit;
    }
}
