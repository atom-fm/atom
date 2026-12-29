<?php

declare(strict_types=1);

namespace App;

use App\Components\Layout;
use App\Controllers\NotesController;
use Atom\Slim\AtomAssets;
use Atom\Slim\AtomView;
use DI\Container;
use Slim\App;
use Slim\Factory\AppFactory;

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
        $app->addErrorMiddleware(false, true, true);

        return $app;
    }
}
