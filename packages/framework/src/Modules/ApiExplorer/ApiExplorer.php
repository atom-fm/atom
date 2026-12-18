<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Di\Injector;
use Atom\Config\Config;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleScope;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use Atom\View\Component\ComponentRegistry;

final readonly class ApiExplorer
{
    public static function module(?string $apiPathPrefix = null): ApiExplorerModule
    {
        return new ApiExplorerModule($apiPathPrefix);
    }

    public static function register(Router $router, string $path = "/atom/api", ?string $apiPathPrefix = null): RouteEntry
    {
        $bindings = \Atom\Di\Bindings::create();
        $module = self::module($apiPathPrefix);
        $applicationComponents = new ComponentRegistry();
        $moduleComponents = new ComponentRegistry($applicationComponents);
        $scope = new ModuleScope($module, $path, $moduleComponents);
        $module->register(new ModuleContext(
            $router,
            Injector::create($bindings),
            $moduleComponents,
            $path,
            $bindings,
            Config::fromEnv(),
            $scope
        ));
        $moduleComponents->seal();

        foreach ($router->routes() as $route) {
            if ($route->getName() === "atom.api-explorer") {
                return $route;
            }
        }

        throw new \RuntimeException("API explorer route was not registered.");
    }
}
