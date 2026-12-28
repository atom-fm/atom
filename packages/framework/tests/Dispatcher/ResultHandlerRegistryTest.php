<?php

declare(strict_types=1);

namespace Atom\Tests\Dispatcher;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\Provider;
use Atom\Dispatcher\ResultHandler\JsonResultHandler;
use Atom\Dispatcher\ResultHandler\StringResultHandler;
use Atom\Dispatcher\ResultHandlerRegistry;
use Atom\Http\Response;
use PHPUnit\Framework\TestCase;

final class ResultHandlerRegistryTest extends TestCase
{
    public function testArrayOnlyConstructsTheJsonHandler(): void
    {
        $responses = 0;
        $injector = new Injector([Provider::factory(Response::class, static function () use (&$responses): Response {
            ++$responses;
            return new Response();
        })]);
        $registry = new ResultHandlerRegistry($injector);

        self::assertInstanceOf(JsonResultHandler::class, $registry->getHandler(["id" => 1]));
        self::assertSame(1, $responses);
        self::assertInstanceOf(StringResultHandler::class, $registry->getHandler("hello"));
        self::assertSame(2, $responses);
    }

    public function testOverridesStillMatchInRegistrationOrder(): void
    {
        $bound = new JsonResultHandler(new Response());
        $parent = new Injector([Provider::value(StringResultHandler::class, $bound)]);
        $registry = new ResultHandlerRegistry($parent->createChild());
        self::assertSame($bound, $registry->getHandler([]));

        $context = new InjectionContext();
        $local = new JsonResultHandler(new Response());
        $context->set(StringResultHandler::class, $local);
        self::assertSame($local, $registry->getHandler([], $context));
        $registry->setHandlers([JsonResultHandler::class, StringResultHandler::class]);
        self::assertNotSame($local, $registry->getHandler([], $context));
    }
}
