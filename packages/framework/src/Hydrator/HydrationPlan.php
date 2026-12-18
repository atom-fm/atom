<?php

declare(strict_types=1);

namespace Atom\Hydrator;

use ReflectionClass;

final readonly class HydrationPlan
{
    /** @var list<HydrationTarget> */
    private array $targets;

    /**
     * @param HydrationTarget[] $constructorParameters
     * @param HydrationTarget[] $properties
     */
    public function __construct(
        public ReflectionClass $reflection,
        public array $constructorParameters,
        public array $properties
    ) {
        $this->targets = [...$constructorParameters, ...$properties];
    }

    /** @return list<HydrationTarget> */
    public function targets(): array
    {
        return $this->targets;
    }

    /** @param mixed[] $arguments */
    public function createInstance(array $arguments = []): object
    {
        return $this->reflection->newInstanceArgs($arguments);
    }
}
