<?php

declare(strict_types=1);

namespace Atom\Console\Commands;

use Atom\Application;
use Atom\Console\Attributes\ConsoleCommand;
use Atom\Console\ConsoleOutput;
use Atom\Di\ProviderKind;

final readonly class InspectionCommands
{
    public function __construct(private Application $application, private ConsoleOutput $output)
    {
    }

    #[ConsoleCommand("modules:list", "List registered modules and their base paths")]
    public function modules(): int
    {
        $rows = [];
        foreach ($this->application->getModules()->mounted() as $scope) {
            $rows[] = [$scope->module::class, $scope->basePath];
        }

        if ($rows === []) {
            $this->output->line("No modules registered.");
        } else {
            $this->output->table(["MODULE", "BASE PATH"], $rows);
        }

        return 0;
    }

    #[ConsoleCommand("services:list", "List explicit service bindings without resolving them")]
    public function services(string $filter = ""): int
    {
        $rows = [];
        $providers = $this->application->getBindings()->providers();
        ksort($providers, SORT_STRING);
        foreach ($providers as $provider) {
            $target = match ($provider->kind) {
                ProviderKind::Type, ProviderKind::Existing => $provider->value,
                ProviderKind::Value => get_debug_type($provider->value),
                ProviderKind::Factory => null,
            };
            if ($filter !== "" && stripos($provider->token, $filter) === false && stripos($target ?? "", $filter) === false) {
                continue;
            }

            $rows[] = [
                $provider->token,
                $provider->kind->name,
                $provider->kind === ProviderKind::Existing ? null : $provider->lifetime->name,
                $target === $provider->token ? "self" : $target,
            ];
        }

        if ($rows === []) {
            $this->output->line("No services found.");
        } else {
            $this->output->table(["SERVICE", "KIND", "LIFETIME", "TARGET"], $rows);
        }

        return 0;
    }
}
