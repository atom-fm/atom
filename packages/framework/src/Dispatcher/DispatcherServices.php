<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderInterface;
use Atom\Di\TypeFactory;
use Atom\Di\TypeInfo;
use Atom\Hydrator\Attributes\Dto;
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
        $bindings->factory(Injector::class, fn(Injector $injector) => $injector)
            ->singleton();

        $bindings->factory(InjectionContext::class, fn(Injector $injector, InjectionContext $context) => $context)
            ->scoped();

        $bindings->type(HydrationPlanFactory::class)->singleton();

        $bindings->type(ValueCoercer::class)->singleton();

        $bindings->type(RequestHydrator::class)->singleton();

        $bindings->type(Router::class)->singleton();

        $bindings->type(ErrorPageHandlerInterface::class, DefaultErrorPageHandler::class)->scoped();

        $bindings->factory(Request::class, fn() => Request::fromGlobals())
            ->scoped();

        $bindings->type(CookieJar::class)->scoped();

        $bindings->type(TrustedProxyMiddleware::class)->scoped();

        $bindings->type(CorsMiddleware::class)->scoped();

        $bindings->type(RequestIdMiddleware::class)->scoped();

        $bindings->type(RequestBodyLimitMiddleware::class)->scoped();

        $bindings->type(TrustedHostMiddleware::class)->scoped();

        $bindings->type(RateLimitMiddleware::class)->scoped();

        $bindings->factory(Response::class,
            static fn(Injector $injector, InjectionContext $context) => new Response(
                $injector->get(CookieJar::class, $context)
            )
        )->scoped();

        $bindings->type(ResponseEmitterInterface::class, ResponseEmitter::class)->singleton();

        $bindings->type(ResultHandlerRegistry::class)->scoped();

        $bindings->type(ResultConverter::class)->scoped();

        $bindings->type(RouteInvoker::class)->singleton();

        $bindings->factory(Dispatcher::class,
            static fn(Injector $injector, InjectionContext $context): Dispatcher => new Dispatcher(
                $injector->get(Router::class, $context),
                $injector,
                $injector->get(RouteInvoker::class, $context),
                $injector->get(ResultConverter::class, $context),
                $context
            )
        )->scoped();

        $bindings->existing(RequestHandlerInterface::class, Dispatcher::class);

        $bindings->addTypeFactory(self::dtoFactory());
    }

    /** @internal */
    public static function dtoFactory(): TypeFactory
    {
        return TypeFactory::match(
            static fn(TypeInfo $type): bool => $type->hasAttribute(Dto::class),
            static fn(string $class, Injector $injector, InjectionContext $context): object =>
                DtoTypeFactory::hydrate($class, $injector, $context),
        );
    }
}
