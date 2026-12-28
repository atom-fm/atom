<?php

declare(strict_types=1);

namespace Atom\Dispatcher;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Dispatcher\ResultHandler\JsonResultHandler;
use Atom\Dispatcher\ResultHandler\StringResultHandler;

class ResultHandlerRegistry
{
    /** @var list<class-string<ResultHandlerInterface>> */
    private array $handlers = [];

    /** @param list<class-string<ResultHandlerInterface>>|null $handlers */
    public function __construct(private Injector $injector, ?array $handlers = null)
    {
        $this->handlers = $handlers ?? [
            StringResultHandler::class,
            JsonResultHandler::class,
        ];
    }

    /** @return list<class-string<ResultHandlerInterface>> */
    public function getHandlers(): array
    {
        return $this->handlers;
    }

    /** @param list<class-string<ResultHandlerInterface>> $handlers */
    public function setHandlers(array $handlers): void
    {
        $this->handlers = $handlers;
    }

    /** @param class-string<ResultHandlerInterface> $handler */
    public function addHandler(string $handler): void
    {
        $this->handlers[] = $handler;
    }

    public function getHandler(mixed $result, ?InjectionContext $context = null): ?ResultHandlerInterface
    {
        $context ??= new InjectionContext();

        foreach ($this->handlers as $handlerType) {
            // The built-in string handler cannot match here, but an application override might.
            $handler = $handlerType === StringResultHandler::class && !is_string($result)
                && method_exists($this->injector, "getIfProvided") // @phpstan-ignore function.alreadyNarrowedType (older atom-fm/di 1.2 releases)
                ? $this->injector->getIfProvided($handlerType, $context)
                : $this->injector->get($handlerType, $context);
            if ($handler !== null && $handler->isMatch($result)) {
                return $handler;
            }
        }
        return null;
    }
}
