<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\KernelEvents;

final class AtomBundle extends AbstractBundle
{
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()->children()
            ->scalarNode("directory")->defaultValue("%kernel.project_dir%/templates")->end()
            ->arrayNode("page_directories")->scalarPrototype()->end()->end()
            ->scalarNode("component_directory")->defaultNull()->end()
            ->booleanNode("strict_components")->defaultFalse()->end()
            ->arrayNode("components")->normalizeKeys(false)->useAttributeAsKey("name")->scalarPrototype()->end()->end()
        ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $services = $configurator->services();
        $services->set(AtomView::class)->args([
            $config["directory"], $config["components"], $config["component_directory"], $config["strict_components"],
        ]);
        $services->set(PageResponder::class)->autowire()
            ->tag("kernel.event_listener", ["event" => KernelEvents::VIEW, "method" => "__invoke"]);
        if ($config["page_directories"] !== []) {
            PageRoutes::register($container, $config["page_directories"]);
        }
        $services->set(AtomAssetsController::class)->tag("controller.service_arguments");
    }
}
