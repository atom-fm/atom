<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\MiddlewareInterface;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use RuntimeException;

final readonly class MiddlewarePipeline implements RequestHandlerInterface
{
    private RequestHandlerInterface $handler;

    /**
     * @param MiddlewareInterface[] $middlewares
     */
    public function __construct(array $middlewares, RequestHandlerInterface $destination)
    {
        $this->handler = self::wrap($destination, $middlewares);
    }

    public function handle(Request $request): Response
    {
        return $this->handler->handle($request);
    }

    /**
     * @param array<class-string<MiddlewareInterface>|MiddlewareInterface> $definitions
     * @return list<MiddlewareInterface>
     */
    public static function resolve(array $definitions, Injector $injector, InjectionContext $context): array
    {
        $resolved = [];
        foreach ($definitions as $definition) {
            $middleware = is_string($definition) ? $injector->get($definition, $context) : $definition;
            if (!$middleware instanceof MiddlewareInterface) {
                throw new RuntimeException("Expected middleware, got " . get_debug_type($middleware) . ".");
            }
            $resolved[] = $middleware;
        }
        return $resolved;
    }

    /** @param MiddlewareInterface[] $middlewares */
    public static function wrap(RequestHandlerInterface $handler, array $middlewares): RequestHandlerInterface
    {
        foreach (array_reverse($middlewares) as $middleware) {
            $handler = new MiddlewareRequestHandler($middleware, $handler);
        }
        return $handler;
    }
}
