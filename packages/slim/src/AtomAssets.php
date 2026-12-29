<?php

declare(strict_types=1);

namespace Atom\Slim;

use Atom\Client\Assets;
use Atom\Components\Components;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use Slim\Interfaces\RouteCollectorProxyInterface;

final class AtomAssets
{
    public static function register(RouteCollectorProxyInterface $routes): void
    {
        $resources = Components::resourceDirectory();
        $files = [
            "atom.js" => Assets::DIRECTORY . "/atom.js",
            "morphdom.js" => Assets::DIRECTORY . "/morphdom.js",
            "atom-morphdom.js" => Assets::DIRECTORY . "/atom-morphdom.js",
            "tabler.min.css" => $resources . "/tabler/tabler.min.css",
            "atom-dialog.css" => $resources . "/css/dialog.css",
        ];

        foreach ($files as $name => $path) {
            $type = str_ends_with($name, ".css") ? "text/css" : "application/javascript";
            $routes->get("/assets/{$name}", function (ServerRequestInterface $request, ResponseInterface $response) use ($path, $type): ResponseInterface {
                $content = file_get_contents($path);
                if ($content === false) {
                    throw new RuntimeException("Unable to read Atom asset: {$path}");
                }
                $response->getBody()->write($content);
                return $response->withHeader("Content-Type", $type . "; charset=UTF-8");
            });
        }
    }
}
