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
