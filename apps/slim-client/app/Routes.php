<?php

declare(strict_types=1);

namespace App;

use App\Components\Layout;
use App\Controllers\NotesController;
use App\Pages\ProductFormPage;
use App\Pages\ProductsPage;
use Atom\Slim\AtomAssets;
use Atom\Slim\AtomView;
use Atom\Slim\PageResponder;
use Atom\View\Component\Slot;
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
        $container->set(AtomView::class, new AtomView(__DIR__ . "/Views", ["NotesLayout" => Layout::class]));

        $app = AppFactory::create(container: $container);
        AtomAssets::register($app);
        if (getenv("ATOM_BROWSER_TESTS") === "1" && PHP_SAPI === "cli-server") {
            require_once dirname(__DIR__, 2) . "/tests/state/Slim.php";
            $app->map(["GET", "POST"], "/browser-state", fn ($request, $response) =>
                $container->get(\Atom\Slim\PageResponder::class)->respond(
                    $request, $response, new \BrowserTests\Slim\StatePage(),
                ));
        }
        $app->map(["GET", "POST"], "/", [NotesController::class, "index"]);
        $app->get("/archive", [NotesController::class, "archive"]);
        $catalogue = function ($request, $response, array $args) {
            if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
                throw new \RuntimeException("Unable to start catalogue session.");
            }
            $products = new Products($_SESSION["products"] ?? null, static function (array $items): void {
                $_SESSION["products"] = $items;
            });
            $product = isset($args["id"]) ? $products->find((int) $args["id"]) : null;
            if (isset($args["id"]) && $product === null) {
                return $response->withStatus(404);
            }
            $page = match ($args["operation"] ?? null) {
                "new", "edit" => new ProductFormPage($products, $product),
                default => new ProductsPage($products, $product),
            };
            $views = new AtomView(
                dirname(__DIR__, 2) . "/yii-catalogue/src/Web/Catalogue",
                ["CatalogueLayout" => CatalogueLayout::class, "Slot" => Slot::class],
                dirname(__DIR__, 2) . "/shared/catalogue",
            );
            return (new PageResponder($views))->respond($request, $response, $page);
        };
        $app->get("/products", $catalogue);
        $app->map(["GET", "POST"], "/products/{operation:new}", $catalogue);
        $app->map(["GET", "POST"], "/products/{id:[0-9]+}/{operation:edit|delete}", $catalogue);
        $app->addErrorMiddleware(false, true, true);

        return $app;
    }
}
