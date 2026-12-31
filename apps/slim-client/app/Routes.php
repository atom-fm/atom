<?php

declare(strict_types=1);

namespace App;

use Atom\Slim\AtomAssets;
use Atom\Slim\AtomView;
use Atom\Slim\PageResponder;
use Atom\Slim\PageRoutes;
use DI\Container;
use Slim\App;
use Slim\Factory\AppFactory;
use Workshop\CatalogueLayout;
use Workshop\Products;

final class Routes
{
    public static function create(): App
    {
        $container = new Container();
        $views = new AtomView(
            dirname(__DIR__, 2) . "/yii-catalogue/src/Web/Catalogue",
            ["CatalogueLayout" => CatalogueLayout::class],
            dirname(__DIR__, 2) . "/shared/catalogue",
        );
        $container->set(Products::class, static fn() => new Products(
            $_SESSION["products"] ?? null,
            static function (array $items): void {
                $_SESSION["products"] = $items;
            },
        ));

        $app = AppFactory::create(container: $container);
        AtomAssets::register($app);
        $directories = [__DIR__ . "/Pages"];
        if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
            $directories[] = dirname(__DIR__) . "/tests/Pages";
        }
        $pages = new PageRoutes(new PageResponder($views), $container->make(...));
        $pages->discover($app, ...$directories);
        $app->addErrorMiddleware(false, true, true);

        return $app;
    }
}
