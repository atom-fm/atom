<?php

declare(strict_types=1);

namespace Atom\Modules\Tabler;

use Atom\Http\HttpStatus;
use Atom\Http\MiddlewareInterface;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use Atom\Module\ModuleContext;
use Atom\Router\RouteEntry;

final class Tabler implements MiddlewareInterface
{
    private const string PATH = "/atom/tabler/1.7.5";
    public const string STYLESHEET = self::PATH . "/tabler.min.css";

    public static function register(ModuleContext $context): RouteEntry
    {
        [$route] = $context->root()->resources(self::PATH, __DIR__ . "/Resources");
        if (!in_array(self::class, $route->getOwnMiddlewares(), true)) {
            $route->middleware(self::class);
        }
        return $route;
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $response = $handler->handle($request);
        if ($response->getStatus() === HttpStatus::Ok->value) {
            $response->header("Cache-Control", "public, max-age=31536000, immutable");
        }
        return $response;
    }
}
