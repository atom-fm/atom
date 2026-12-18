<?php

declare(strict_types=1);

namespace App;

use App\Controllers\NotesController;
use App\View\ViewRendererFactory;
use Slim\App;
use Atom\Client\Assets;
use Atom\View\Render\ViewRenderer;
use DI\Container;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Factory\AppFactory;

final class Routes
{
    public static function create(): App
    {
        $container = new Container();
        $container->set(ViewRenderer::class, \DI\factory([ViewRendererFactory::class, "create"]));

        AppFactory::setContainer($container);
        $app = AppFactory::create();
        $container->set(ResponseFactoryInterface::class, $app->getResponseFactory());
        $app->get("/", [NotesController::class, "index"]);
        $app->post("/", [NotesController::class, "store"]);
        $app->get("/archive", [NotesController::class, "archive"]);

        $app->get("/assets/atom.js", function (ServerRequestInterface $request, ResponseInterface $response): ResponseInterface {
            $response->getBody()->write(file_get_contents(Assets::DIRECTORY . "/atom.js"));
            return $response->withHeader("Content-Type", "application/javascript");
        });

        return $app;
    }
}
