<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Api\ApiModelBuilder;
use Atom\Http\Response;
use Atom\Http\Request;
use Atom\Router\MatchedRoute;
use Atom\Router\Router;

final class ApiExplorerController
{
    public function index(MatchedRoute $route, Response $response): Response
    {
        $options = $route->getRouteEntry()->getMetadataOfType(ApiExplorerOptions::class);
        $html = file_get_contents(__DIR__ . "/Resources/index.html");
        if ($html === false) {
            throw new \RuntimeException("API Explorer assets are missing.");
        }

        return $response->header("Content-Type", "text/html; charset=utf-8")
            ->content(str_replace("__EXPLORER_ASSETS__", htmlspecialchars($options->resourcePath, ENT_QUOTES), $html));
    }

    public function catalog(Router $router, ApiModelBuilder $builder, MatchedRoute $route, Response $response): Response
    {
        $options = $route->getRouteEntry()->getMetadataOfType(ApiExplorerOptions::class);
        return $response->json($builder->describe($router, $options->apiPathPrefix));
    }

    public function tryRequest(Request $request, ApiExplorerRequestRunner $runner, Response $response): Response
    {
        $form = $request->post();
        $method = strtoupper($form->string("method", "GET"));
        $preview = $runner->preview($method, $form->string("url", "/"), $form->string("body", "{}"));
        return $response->json(["preview" => $preview]);
    }
}
