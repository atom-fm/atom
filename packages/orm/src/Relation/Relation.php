<?php

declare(strict_types=1);

namespace Atom\Orm\Relation;

use Atom\Orm\ColumnMetadata;
use Atom\Orm\Db;
use Atom\Orm\EntityMetadata;
use Atom\Orm\EntityMetadataFactory;
use Atom\Orm\RelationMetadata;
use InvalidArgumentException;
use RuntimeException;

abstract class Relation
{
    public function __construct(
        protected readonly RelationMetadata $relation,
        protected readonly EntityMetadataFactory $metadataFactory
    ) {
    }

    /** @param object[] $models */
    abstract public function load(Db $db, array $models): void;

    /** @param object[] $models */
    protected function loadByKeys(
        Db $db,
        array $models,
        string $parentKey,
        string $relatedKey,
        bool $many = false
    ): void {
        if ($models === []) {
            return;
        }

        $parent = $this->metadataFactory->for($models[0]::class);
        $belongsTo = $this->relation->type === RelationMetadata::BELONGS_TO;
        $key = $this->column($parent, $parentKey, $belongsTo ? "Foreign" : "Local");
        $values = [];
        foreach ($models as $model) {
            $value = $key->getValue($model);
            if ($value !== null) {
                $values[(string) $value] = $value;
            }
        }

        $matches = $values === [] ? [] : $this->fetchMatches(
            $db, $relatedKey, $belongsTo ? "Owner" : "Foreign", array_values($values), $many
        );
        $empty = $many ? [] : null;
        foreach ($models as $model) {
            $value = $key->getValue($model);
            $this->relation->setValue($model, $value === null ? $empty : ($matches[(string) $value] ?? $empty));
        }
    }

    /**
     * @param list<mixed> $values
     * @return array<array-key, object|list<object>>
     */
    private function fetchMatches(Db $db, string $name, string $role, array $values, bool $many): array
    {
        $related = $this->metadataFactory->for($this->relation->relatedClass);
        $key = $this->column($related, $name, $role);
        $query = $db->select($related->className)->where($key->columnName, $values);
        foreach ($this->relation->orderBy as $order) {
            $column = $related->column($order);
            if ($column === null || !$column->select) {
                throw new InvalidArgumentException("Order column '{$order}' must be a mapped selectable column on {$related->className}.");
            }
            $query->orderBy($column->columnName);
        }

        $matches = [];
        foreach ($query->all() as $row) {
            $value = (string) $key->getValue($row);
            if ($many) {
                $matches[$value][] = $row;
            } else {
                $matches[$value] = $row;
            }
        }
        return $matches;
    }

    private function column(EntityMetadata $metadata, string $name, string $role): ColumnMetadata
    {
        return $metadata->column($name)
            ?? throw new RuntimeException("{$role} key '{$name}' is not mapped on {$metadata->className}.");
    }
}
