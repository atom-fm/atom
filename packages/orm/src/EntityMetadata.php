<?php

declare(strict_types=1);

namespace Atom\Orm;

use ReflectionClass;
use RuntimeException;

final readonly class EntityMetadata
{
    /** @var class-string */
    public string $className;
    /** @var ReflectionClass<object> */
    private ReflectionClass $reflection;
    /** @var ColumnMetadata[] */
    private array $keys;
    private ?ColumnMetadata $autoIncrementKey;
    /** @var ColumnMetadata[] */
    private array $selectable;
    /** @var ColumnMetadata[] */
    private array $insertable;
    /** @var ColumnMetadata[] */
    private array $updatable;

    /**
     * @param class-string|ReflectionClass<object> $className
     * @param ColumnMetadata[] $columns
     * @param RelationMetadata[] $relations
     */
    public function __construct(
        string|ReflectionClass $className,
        public string $tableName,
        public array $columns,
        public array $relations = []
    ) {
        $this->reflection = is_string($className) ? new ReflectionClass($className) : $className;
        $this->className = $this->reflection->getName();
        $this->keys = array_values(array_filter($columns, static fn(ColumnMetadata $column) => $column->primaryKey));
        $this->autoIncrementKey = array_find($this->keys, static fn(ColumnMetadata $key) => $key->autoIncrement);
        $this->selectable = array_values(array_filter($columns, static fn(ColumnMetadata $column) => $column->select));
        $this->insertable = array_values(array_filter($columns, static fn(ColumnMetadata $column) => $column->insert));
        $this->updatable = array_values(array_filter($columns, static fn(ColumnMetadata $column) => $column->update));
    }

    public function newInstance(): object
    {
        return $this->reflection->newInstanceWithoutConstructor();
    }

    /**
     * @return ColumnMetadata[]
     */
    public function primaryKeys(): array
    {
        return $this->keys;
    }

    public function primaryKey(): ?ColumnMetadata
    {
        return count($this->keys) === 1 ? $this->keys[0] : null;
    }

    public function requirePrimaryKey(): ColumnMetadata
    {
        return $this->primaryKey()
            ?? throw new RuntimeException("Entity {$this->className} must define a single primary key.");
    }

    public function autoIncrementKey(): ?ColumnMetadata
    {
        return $this->autoIncrementKey;
    }

    /**
     * @return ColumnMetadata[]
     */
    public function selectableColumns(): array
    {
        return $this->selectable;
    }

    /**
     * @return ColumnMetadata[]
     */
    public function insertableColumns(): array
    {
        return $this->insertable;
    }

    /**
     * @return ColumnMetadata[]
     */
    public function updatableColumns(): array
    {
        return $this->updatable;
    }

    public function column(string $name): ?ColumnMetadata
    {
        foreach ($this->columns as $column) {
            if ($column->propertyName === $name || $column->columnName === $name) {
                return $column;
            }
        }

        return null;
    }

    public function relation(string $name): ?RelationMetadata
    {
        foreach ($this->relations as $relation) {
            if ($relation->propertyName === $name) {
                return $relation;
            }
        }

        return null;
    }
}
