<?php

declare(strict_types=1);

namespace Atom\Module;

final class ModuleRegistry
{
    /** @var list<ModuleRegistration> */
    private array $registrations = [];

    /** @var list<ModuleScope> */
    private array $mounted = [];

    /** @internal */
    public function recordMount(ModuleScope $scope): void
    {
        $this->mounted[] = $scope;
    }

    /** @return list<ModuleScope> */
    public function mounted(): array
    {
        return $this->mounted;
    }

    public function add(ModuleInterface $module, string $basePath = ""): self
    {
        $this->registrations[] = new ModuleRegistration($module, $basePath);

        return $this;
    }

    /**
     * @return list<ModuleRegistration>
     */
    public function all(): array
    {
        return $this->registrations;
    }
}
