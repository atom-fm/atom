<?php

declare(strict_types=1);

namespace Atom\Orm;

use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\BelongsTo;
use Atom\Orm\Attributes\HasMany;
use Atom\Orm\Attributes\HasOne;
use Atom\Orm\Attributes\Table;
use ReflectionAttribute;
use ReflectionClass;

final class EntityMetadataFactory
{
    /** @var array<class-string, EntityMetadata> Class mappings contain no connection or row state. */
    private static array $cache = [];

    /**
     * @param class-string $className
     */
    public function for(string $className): EntityMetadata
    {
        return self::$cache[$className] ??= $this->build($className);
    }

    /**
     * @param class-string $className
     */
    private function build(string $className): EntityMetadata
    {
        $class = new ReflectionClass($className);
        $table = $class->getAttributes(Table::class)[0] ?? null;
        $tableName = $table?->newInstance()->name ?? $this->defaultTableName($class->getShortName());
        $columns = [];
        $relations = [];

        foreach ($class->getProperties() as $property) {
            $attribute = $property->getAttributes(Column::class, ReflectionAttribute::IS_INSTANCEOF)[0] ?? null;
            if ($attribute !== null) {
                $columns[] = ColumnMetadata::fromProperty($property, $attribute->newInstance());
            }

            $relation = $property->getAttributes(BelongsTo::class)[0] ?? null;
            if ($relation !== null) {
                $relations[] = RelationMetadata::belongsTo($property, $relation->newInstance());
            }

            $relation = $property->getAttributes(HasOne::class)[0] ?? null;
            if ($relation !== null) {
                $relations[] = RelationMetadata::hasOne($property, $relation->newInstance());
            }

            $relation = $property->getAttributes(HasMany::class)[0] ?? null;
            if ($relation !== null) {
                $relations[] = RelationMetadata::hasMany($property, $relation->newInstance());
            }
        }

        return new EntityMetadata($class, $tableName, $columns, $relations);
    }

    private function defaultTableName(string $className): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $className));
    }
}
