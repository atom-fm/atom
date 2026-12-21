<?php

declare(strict_types=1);

namespace Atom\Hydrator;

use Atom\Hydrator\Attributes\Dto;
use PropertyHookType;
use ReflectionClass;

final class HydrationPlanFactory
{
    /** @var array<string, HydrationPlan> */
    private array $plans = [];

    /** @var array<string, HydrationPlan|null> Null marks a class without #[Dto]. */
    private array $dtoPlans = [];

    public function for(string $className): HydrationPlan
    {
        return $this->plans[$className] ??= $this->build(new ReflectionClass($className));
    }

    public function forDto(string $className): ?HydrationPlan
    {
        if (array_key_exists($className, $this->dtoPlans)) {
            return $this->dtoPlans[$className];
        }

        $reflection = $this->plans[$className]->reflection ?? new ReflectionClass($className);
        if ($reflection->getAttributes(Dto::class) === []) {
            $this->dtoPlans[$className] = null;
            return null;
        }

        $plan = $this->plans[$className] ??= $this->build($reflection);
        return $this->dtoPlans[$className] = $plan;
    }

    private function build(ReflectionClass $reflection): HydrationPlan
    {
        $constructorParameters = [];
        $promoted = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $constructorParameters[] = HydrationTarget::fromParameter($parameter);
            if ($parameter->isPromoted()) {
                $promoted[$parameter->getName()] = true;
            }
        }

        $properties = [];
        foreach ($reflection->getProperties() as $property) {
            if ($property->isStatic() || $property->isReadOnly() || isset($promoted[$property->getName()])) {
                continue;
            }
            if ($property->isVirtual() && !$property->hasHook(PropertyHookType::Set)) {
                continue;
            }

            $properties[] = HydrationTarget::fromProperty($property);
        }

        return new HydrationPlan($reflection, $constructorParameters, $properties);
    }
}
