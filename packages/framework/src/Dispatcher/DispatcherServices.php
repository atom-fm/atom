<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderInterface;
use Atom\Hydrator\HydrationPlanFactory;
use Atom\Hydrator\RequestHydrator;
use Atom\Hydrator\ValueCoercer;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Modules\ErrorPages\DefaultErrorPageHandler;
use Atom\Http\Request;
use Atom\Http\CookieJar;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use Atom\Http\TrustedProxyMiddleware;
use Atom\Http\CorsMiddleware;
use Atom\Http\RequestIdMiddleware;
use Atom\Http\RequestBodyLimitMiddleware;
use Atom\Http\TrustedHostMiddleware;
use Atom\Http\RateLimitMiddleware;
use Atom\Router\Router;

final class DispatcherServices implements ServiceProviderInterface
{
    public function register(Bindings $bindings): void
    {
        $bindings->bind(Injector::class)
            ->toFactory(fn(Injector $injector) => $injector)
            ->singleton();

        $bindings->bind(InjectionContext::class)
            ->toFactory(fn(Injector $injector, InjectionContext $context) => $context)
            ->scoped();

        $bindings->bind(HydrationPlanFactory::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(ValueCoercer::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(RequestHydrator::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(Router::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(ErrorPageHandlerInterface::class)
            ->to(DefaultErrorPageHandler::class)
            ->scoped();

        $bindings->bind(Request::class)
            ->toFactory(fn() => Request::fromGlobals())
            ->scoped();

        $bindings->bind(CookieJar::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(TrustedProxyMiddleware::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(CorsMiddleware::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(RequestIdMiddleware::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(RequestBodyLimitMiddleware::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(TrustedHostMiddleware::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(RateLimitMiddleware::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(Response::class)
            ->toFactory(fn(Injector $injector, InjectionContext $context) => new Response(
                $injector->get(CookieJar::class, $context)
            ))
            ->scoped();

        $bindings->bind(ResponseEmitterInterface::class)
            ->to(ResponseEmitter::class)
            ->singleton();

        $bindings->bind(ResultHandlerRegistry::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(ResultConverter::class)
            ->toSelf()
            ->scoped();

        $bindings->bind(RouteInvoker::class)
            ->toSelf()
            ->singleton();

        $bindings->bind(Dispatcher::class)
            ->toFactory(static fn(Injector $injector, InjectionContext $context): Dispatcher => new Dispatcher(
                $injector->get(Router::class, $context),
                $injector,
                $injector->get(RouteInvoker::class, $context),
                $injector->get(ResultConverter::class, $context),
                $context
            ))
            ->scoped();

        $bindings->bind(RequestHandlerInterface::class)
            ->toExisting(Dispatcher::class);

        $bindings->addTypeFactory(DtoTypeFactory::create());
    }
}
