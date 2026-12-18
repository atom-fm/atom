<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\Router\MatchedRoute;
use ReflectionMethod;

final readonly class PageActionInvoker implements PageActionInvokerInterface
{
    public function __construct(
        private Injector $injector,
        private InjectionContext $context,
        private PageActionParameterBinder $binder,
        private Page $page,
        private Request $request,
        private MatchedRoute $route
    ) {}

    public function invoke(object $target, ReflectionMethod $method, PageActionCall $call): mixed
    {
        $parameters = $this->binder->bind($this->page, $this->request, $this->route, $call, $method);

        try {
            return $this->injector->invoke([$target, $method->getName()], $parameters, $this->context);
        } catch (DependencyResolutionException $exception) {
            throw new PageActionException(
                "Unable to invoke page action '{$call->fullName()}' on " . $target::class . "::" . $method->getName() .
                "(). " . $exception->getMessage(),
                previous: $exception
            );
        }
    }
}
