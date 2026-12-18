<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Router\MatchedRoute;

final readonly class PageInitializer
{
    public function __construct(
        private Injector $injector,
        private InjectionContext $context,
        private PageStateSerializerInterface $state,
        private PageInputHydratorInterface $input,
        private PageConstructorParameterBinder $constructorParameters
    ) {}

    /** @param class-string<Page> $pageClass */
    public function create(string $pageClass, ?Request $request, ?MatchedRoute $route, ?string $state): Page
    {
        $parameters = $request === null ? [] : $this->constructorParameters->bind($pageClass, $request, $route);
        $page = $this->injector->instantiate($pageClass, $parameters, $this->context);
        if ($request !== null) {
            $this->state->deserialize($page, $state);
        }

        return $page;
    }

    public function initialize(Page $page, ?Request $request, ?MatchedRoute $route): ?Response
    {
        if ($request !== null && $route !== null) {
            $this->input->hydrateProperties($page, $request, $route);
        }

        // init() can select the form to hydrate or end the request early.
        $response = $page->init();
        if ($response instanceof Response) {
            return $response;
        }

        if ($request !== null && $route !== null) {
            $this->input->hydrateForms($page, $request, $route);
        }

        return null;
    }
}
