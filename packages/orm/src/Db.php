<?php

declare(strict_types=1);

namespace Atom\Orm;

use Atom\Sql\Command;
use Atom\Sql\Query;
use Atom\Sql\SqlQueryInterface;
use RuntimeException;

final readonly class Db
{
    public function __construct(
        private PdoConnection $connection,
        private RowHydrator $hydrator = new RowHydrator()
    ) {
    }

    public function connection(): PdoConnection
    {
        return $this->connection;
    }

    /** @param class-string $className */
    public function metadata(string $className): EntityMetadata
    {
        return $this->hydrator->metadataFactory()->for($className);
    }

    public function compile(SqlQueryInterface $query): Command
    {
        return $this->connection->compile($query);
    }

    /**
     * @template T of object
     * @param class-string<T>|string $tableOrClass
     * @return ($tableOrClass is class-string<T> ? DbSelect<T> : DbSelect<array<string, mixed>>)
     */
    public function select(string $tableOrClass, ?string $alias = null): DbSelect
    {
        if (class_exists($tableOrClass)) {
            $metadata = $this->metadata($tableOrClass);
            $table = $metadata->tableName;
            $qualifier = $alias ?? $table;
            $select = Query::select($alias === null ? $table : "$table $alias")
                ->setModelColumns(...array_map(
                    static fn (ColumnMetadata $column): string => "{$qualifier}.{$column->columnName}",
                    $metadata->selectableColumns(),
                ));

            /** @var DbSelect<T> $builder */
            $builder = new DbSelect($this, $select, $tableOrClass);
            return $builder;
        }

        /** @var DbSelect<array<string, mixed>> $builder */
        $builder = new DbSelect($this, Query::select($alias === null ? $tableOrClass : "$tableOrClass $alias"));
        return $builder;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function execute(string|SqlQueryInterface|Command $query, array $parameters = []): int
    {
        return $this->connection->execute($query, $parameters);
    }

    public function insert(object $entity): int
    {
        return $this->write($entity, $this->metadata($entity::class), updateKey: null);
    }

    public function update(object $entity): int
    {
        $metadata = $this->metadata($entity::class);
        return $this->write($entity, $metadata, $metadata->requirePrimaryKey());
    }

    public function save(object $entity): int
    {
        $metadata = $this->metadata($entity::class);
        $key = $metadata->requirePrimaryKey();
        $value = $key->getValueOrNull($entity);

        return $this->write($entity, $metadata, $value === null || $value === "" ? null : $key);
    }

    private function write(object $entity, EntityMetadata $metadata, ?ColumnMetadata $updateKey): int
    {
        if ($updateKey === null) {
            $values = [];
            foreach ($metadata->insertableColumns() as $column) {
                $values[$column->columnName] = $this->writeValue($entity, $column, $column->onInsert);
            }
            $affected = $this->insertRow($entity, $metadata, $values);
        } else {
            $values = $this->updateValues($entity, $metadata);
            if ($values === []) {
                return 0;
            }
            $affected = $this->execute(
                Query::update($metadata->tableName)
                    ->set($values)
                    ->where($updateKey->columnName, $updateKey->getValue($entity))
            );
        }

        if ($affected > 0 && $entity instanceof Model) {
            $entity->syncOriginalValues(array_keys($values));
        }
        return $affected;
    }

    /** @param array<string, mixed> $values */
    private function insertRow(object $entity, EntityMetadata $metadata, array $values): int
    {
        $query = Query::insert($metadata->tableName)->values($values);
        $key = $metadata->autoIncrementKey();
        if ($key === null) {
            return $this->execute($query);
        }

        if ($values === []) {
            $query->defaultValues();
        }
        [$affected, $id] = $this->connection->insertWithGeneratedKey($query, $key->columnName);
        if ($id !== false) {
            $key->setValue($entity, $this->coercePrimaryKey($id, $key->propertyType));
        }
        return $affected;
    }

    /** @return array<string, mixed> */
    private function updateValues(object $entity, EntityMetadata $metadata): array
    {
        $model = $entity instanceof Model;
        $values = $model ? $entity->changedValues() : [];
        $originals = $model ? $entity->originalValues() : [];

        foreach ($metadata->updatableColumns() as $column) {
            $name = $column->columnName;
            if ($model && $column->onUpdate === null) {
                continue;
            }
            // Never populate a hidden model column that was neither loaded nor edited.
            if ($model && !$column->select && !array_key_exists($name, $originals) && !array_key_exists($name, $values)) {
                continue;
            }
            $values[$name] = $this->writeValue($entity, $column, $column->onUpdate);
        }
        return $values;
    }

    public function delete(object $entity): int
    {
        $metadata = $this->metadata($entity::class);
        $primaryKey = $metadata->requirePrimaryKey();

        return $this->execute(
            Query::delete($metadata->tableName)
                ->where($primaryKey->columnName, $primaryKey->getValue($entity))
        );
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<int, array<string, mixed>>
     */
    public function all(string|SqlQueryInterface|Command $query, array $parameters = []): array
    {
        return $this->connection->all($query, $parameters);
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>|null
     */
    public function first(string|SqlQueryInterface|Command $query, array $parameters = []): ?array
    {
        return $this->connection->first($query, $parameters);
    }

    /**
     * @param class-string $className
     * @param array<string, mixed> $parameters
     */
    public function firstAs(string $className, string|SqlQueryInterface|Command $query, array $parameters = []): ?object
    {
        $row = $this->first($query, $parameters);
        return $row === null ? null : $this->hydrator->hydrate($className, $row);
    }

    /**
     * @param class-string $className
     * @param array<string, mixed> $parameters
     * @return object[]
     */
    public function allAs(string $className, string|SqlQueryInterface|Command $query, array $parameters = []): array
    {
        return array_map(
            fn(array $row): object => $this->hydrator->hydrate($className, $row),
            $this->all($query, $parameters)
        );
    }

    public function load(object $entity, string ...$relations): object
    {
        $this->loadMany([$entity], ...$relations);
        return $entity;
    }

    /**
     * @param object[] $entities
     * @return object[]
     */
    public function loadMany(array $entities, string ...$relations): array
    {
        if ($entities !== [] && $relations !== []) {
            $this->loadRelationPaths($entities[0]::class, $entities, $relations);
        }
        return $entities;
    }

    /**
     * @param class-string $className
     * @param object[] $entities
     * @param string[] $paths
     */
    private function loadRelationPaths(string $className, array $entities, array $paths): void
    {
        $branches = [];
        foreach ($paths as $path) {
            $parts = explode(".", $path, 2);
            $branches[$parts[0]] ??= [];
            if (isset($parts[1])) {
                $branches[$parts[0]][] = $parts[1];
            }
        }

        $factory = $this->hydrator->metadataFactory();
        $metadata = $factory->for($className);
        foreach ($branches as $relationName => $nested) {
            $relation = $metadata->relation((string) $relationName);
            if ($relation === null) {
                throw new RuntimeException("Relation '{$relationName}' is not defined on {$className}.");
            }

            $relation->assertConnection($this, (string) $relationName);
            $relation->createRelation($factory)->load($this, $entities);
            if ($nested !== []) {
                $this->loadRelationPaths($relation->relatedClass, $relation->relatedModels($entities), $nested);
            }
        }
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function scalar(string|SqlQueryInterface|Command $query, array $parameters = []): mixed
    {
        return $this->connection->scalar($query, $parameters);
    }

    public function transaction(callable $callback): mixed
    {
        return $this->connection->transaction(fn() => $callback($this));
    }

    /**
     * @param array<string, DbSelect<*>> $queries
     * @return array<string, int>
     */
    public function counts(array $queries): array
    {
        if ($queries === []) {
            return [];
        }

        $columns = [];
        $parameters = [];
        foreach ($queries as $name => $query) {
            if (!is_string($name) || $name === "" || !$query instanceof DbSelect) {
                throw new \InvalidArgumentException("Counts require a query for each non-empty string key.");
            }
            $index = count($columns);
            $command = $query->countCommand($this->connection)->withParameterPrefix("c{$index}_");
            $columns[] = "({$command->sql}) AS c{$index}";
            $parameters += $command->parameters;
        }

        $row = $this->first("SELECT " . implode(", ", $columns), $parameters);
        return array_combine(array_keys($queries), array_map("intval", array_values($row)));
    }

    private function coercePrimaryKey(string $value, string $type): mixed
    {
        return match ($type) {
            "int" => (int) $value,
            "float" => (float) $value,
            default => $value,
        };
    }

    private function writeValue(object $entity, ColumnMetadata $column, ?string $provider): mixed
    {
        $value = $provider === null
            ? $column->getValue($entity)
            : $this->provideValue($entity, $column, $provider);
        $value = $column->toDatabase($value);

        return $entity instanceof Model ? $entity::toDatabaseValue($value) : Model::toDatabaseValue($value);
    }

    /**
     * @param class-string<ColumnValueProviderInterface> $providerClass
     */
    private function provideValue(object $entity, ColumnMetadata $column, string $providerClass): mixed
    {
        $provider = new $providerClass();
        if (!$provider instanceof ColumnValueProviderInterface) {
            throw new RuntimeException("Column value provider '{$providerClass}' must implement ColumnValueProviderInterface.");
        }

        $value = $provider->value($entity, $column);
        $column->setValue($entity, $value);
        return $value;
    }
}
