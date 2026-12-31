<?php

declare(strict_types=1);

namespace Atom\Symfony;

use Atom\Page\CompiledPageRoute;
use Atom\Page\PageDescriptor;
use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageParameter;
use Atom\Page\PageRouteCompiler;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/** Discover once during container compilation. Symfony caches the resulting routes. */
final readonly class PageRoutes
{
    public function __construct(private array $routes, private array $directories) {}

    public static function register(ContainerBuilder $container, array $directories): void
    {
        $directories = $container->getParameterBag()->resolveValue($directories);
        $discovery = new PageDiscovery();
        $descriptors = [];
        foreach ($directories as $directory) {
            $container->addResource(new DirectoryResource($directory, '/\.php$/'));
            array_push($descriptors, ...$discovery->discover($directory, RoutedPage::class));
        }

        $routes = [];
        foreach ((new PageRouteCompiler())->compile($descriptors) as $plan) {
            $route = $plan->descriptor;
            if ($route->middlewares !== []) {
                throw new PageDiscoveryException("Use Symfony access controls for {$route->path}.");
            }
            $name = $route->name ?? "atom_page_" . sha1($route->path);
            if ($name === "" || isset($routes[$name])) {
                throw new PageDiscoveryException("Invalid or duplicate Symfony route name: {$name}");
            }

            $class = $route->pageClass;
            if (!$container->hasDefinition($class)) {
                $container->register($class, $class)->setAutowired(true);
            }
            $container->getDefinition($class)->setShared(false);

            // Inline immutable metadata so the generated controller needs no directory scan.
            $definition = new Definition(CompiledPageRoute::class, [
                new Definition(PageDescriptor::class, array_values(get_object_vars($route))),
                $plan->placeholders,
                $plan->actionMethods,
                array_map(static fn(PageParameter $field) =>
                    new Definition(PageParameter::class, array_values(get_object_vars($field))), $plan->bindings),
            ]);
            $id = "atom.page_controller." . $name;
            $container->register($id, PageController::class)->setPublic(true)->setArguments([
                $definition,
                new ServiceClosureArgument(new Reference($class)),
                new Reference(PageResponder::class),
                new Reference("router"),
            ]);
            $requirements = [];
            foreach ($plan->placeholders as $key => $type) {
                if ($type === "int") {
                    $requirements[$key] = '\d+';
                }
            }
            $methods = in_array("POST", $plan->actionMethods, true) ? ["GET", "POST"] : ["GET"];
            $routes[$name] = [$route->path, $id, $requirements, $methods];
        }
        $container->register(self::class, self::class)->setArguments([$routes, $directories])
            ->addTag("routing.route_loader");
    }

    public function __invoke(): RouteCollection
    {
        $collection = new RouteCollection();
        foreach ($this->directories as $directory) {
            $collection->addResource(new DirectoryResource($directory, '/\.php$/'));
        }
        foreach ($this->routes as $name => [$path, $id, $requirements, $methods]) {
            $collection->add($name, new Route($path, ["_controller" => $id], $requirements, methods: $methods));
        }
        return $collection;
    }
}
