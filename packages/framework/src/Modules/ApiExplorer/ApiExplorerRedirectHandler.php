<?php

declare(strict_types=1);

namespace Atom\Modules\ApiExplorer;

use Atom\Http\Response;
use Atom\Router\MatchedRoute;

final readonly class ApiExplorerRedirectHandler
{
    public function redirect(MatchedRoute $route, Response $response): Response
    {
        return $response->redirect(ApiExplorerOptions::fromRoute($route)->pagePath);
    }
}
