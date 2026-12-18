<?php

declare(strict_types=1);

namespace Atom\Http;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Dispatcher\MiddlewarePipeline;

abstract class MiddlewareGroup implements MiddlewareInterface
{
    /** @var list<MiddlewareInterface> */
    private readonly array $members;

    final public function __construct(Injector $injector, InjectionContext $context)
    {
        $this->members = MiddlewarePipeline::resolve($this->middlewares(), $injector, $context);
    }

    /** @return array<class-string<MiddlewareInterface>|MiddlewareInterface> */
    abstract protected function middlewares(): array;

    final public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        return MiddlewarePipeline::wrap($handler, $this->members)->handle($request);
    }
}
