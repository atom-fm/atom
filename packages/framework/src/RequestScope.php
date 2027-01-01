<?php

declare(strict_types=1);

namespace Atom;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\Profiler\Profiler;
use Atom\Router\MatchedRoute;
use Closure;
use LogicException;

final readonly class RequestScope
{
    public InjectionContext $context;
    public RequestCleanup $cleanup;

    /** @internal Created by Application for each dispatch. */
    public function __construct(
        private Injector $injector,
        ?Request $request,
        public ?Profiler $profiler,
        public ?self $parent,
    ) {
        $this->context = new InjectionContext();
        $this->cleanup = new RequestCleanup();
        $this->context->set(self::class, $this);
        $this->context->set(RequestCleanup::class, $this->cleanup);
        if ($request !== null) {
            $this->context->set(Request::class, $request);
        }
        if ($profiler !== null) {
            $this->context->set(Profiler::class, $profiler);
        }
    }

    /** @internal */
    public function finish(): void
    {
        try {
            $this->cleanup->run();
        } finally {
            $this->context->dispose();
        }
    }

    public function isNested(): bool
    {
        return $this->parent !== null;
    }

    public function getRoute(): ?MatchedRoute
    {
        $route = $this->context->get(MatchedRoute::class);
        return $route instanceof MatchedRoute ? $route : null;
    }

    public function get(string $token): mixed
    {
        if ($this->cleanup->isClosed()) {
            throw new LogicException("The request scope has ended.");
        }
        return $this->injector->get($token, $this->context);
    }

    /** @param Closure(): void $callback */
    public function defer(Closure $callback): void
    {
        $this->cleanup->defer($callback);
    }
}
