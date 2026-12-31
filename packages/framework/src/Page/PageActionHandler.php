<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Router\MatchedRoute;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;

final readonly class PageActionHandler
{
    private PageInitializer $initializer;

    public function __construct(
        private Injector $injector,
        private InjectionContext $context,
        PageStateSerializerInterface $state = new JsonPageStateSerializer(),
        PageInputHydratorInterface $input = new PageInputHydrator(),
        private PageActionParameterBinder $parameters = new PageActionParameterBinder(),
        PageConstructorParameterBinder $constructorParameters = new PageConstructorParameterBinder()
    ) {
        $this->initializer = new PageInitializer($injector, $context, $state, $input, $constructorParameters);
    }

    /** Route entry point. Redirects and direct responses need no renderer. */
    public function dispatch(MatchedRoute $route, Request $request): mixed
    {
        return $this->handle(null, $route, $request);
    }

    private function renderer(?PageRenderer $pages): PageRenderer
    {
        return $pages ?? $this->injector->get(PageRenderer::class, $this->context);
    }

    public function handle(?PageRenderer $pages, MatchedRoute $route, Request $request): mixed
    {
        $metadata = $route->getRouteEntry()->getMetadataOfType(PageRouteMetadata::class);

        if (!$metadata instanceof PageRouteMetadata) {
            throw new PageActionException("Page route metadata is missing.");
        }

        $post = $request->post();
        $expression = $post->has("_action") ? $post->get("_action") : "default";
        if (!is_string($expression)) {
            throw new InvalidPageActionInputException("Page action expression must be a string.");
        }
        $call = (new PageActionParser())->parse($expression);

        $state = (new PageStateTransport($this->injector, $this->context))->load($metadata->pageClass, $request, $post->string("_state"));
        $page = $this->initializer->create($metadata->pageClass, $request, $route, $state);
        $response = $this->initializer->initialize($page, $request, $route);
        if ($response !== null) {
            return $response;
        }
        if ($page->hasFormInputErrors()) {
            return $this->renderer($pages)->renderPrepared($page, $route->getRouteParams());
        }

        $dispatcher = new PageActionDispatcher(Page::class);
        $invocation = $dispatcher->dispatch(
            $page,
            $call,
            $request->getMethod(),
            new PageActionInvoker($this->injector, $this->context, $this->parameters, $page, $request, $route),
            static function (ReflectionProperty $property, PageActionCall $call) use ($request, $dispatcher): bool {
                if ($call->name !== "save" || count($call->targetPath) !== 1 || $property->getAttributes(FormModel::class) === []) {
                    return false;
                }

                $type = $property->getType();
                if (!$type instanceof ReflectionNamedType || !is_a($type->getName(), Form::class, true)) {
                    return false;
                }

                // A form selected at render time can be unavailable by the time it is submitted.
                $dispatcher->resolveAction(new ReflectionClass($type->getName()), $request->getMethod(), $call);
                return true;
            }
        );

        return $this->resolveResult($invocation, $page, $pages, $route, $request)
            ?? $this->renderer($pages)->renderPrepared($page, $route->getRouteParams());
    }

    /** A null result keeps the current page and its submitted values. */
    private function resolveResult(
        ?PageActionInvocation $invocation,
        Page $page,
        ?PageRenderer $pages,
        MatchedRoute $route,
        Request $request
    ): mixed {
        if ($invocation === null) {
            return null;
        }

        $target = $invocation->target;
        $result = $invocation->result;
        if ($result instanceof ActionResult && ($target === $page || $target instanceof Form)) {
            if ($page->errors()->failed()) {
                return null;
            }
            if ($result->message !== "") {
                $page->flash($result->message);
            }

            return $this->navigate($pages, $page, $route, $request, $result);
        }

        if ($result !== null && !is_bool($result)) {
            return $result;
        }

        $failed = $result === false || $page->errors()->failed();
        if ($result === null && $failed) {
            $this->injector->get(Response::class, $this->context)->status(HttpStatus::UnprocessableContent);
            return null;
        }

        // A form save returns validation/persistence status, not response content.
        if ($target instanceof Form && $invocation->method->getName() === "save" && is_bool($result)) {
            $result = $result ? $page->formSaved($target) : null;
        }

        if ($result instanceof Response || !(new PageUri())->hasBindings($page)) {
            return $result;
        }

        return $failed ? null : $this->navigate($pages, $page, $route, $request);
    }

    private function navigate(
        ?PageRenderer $pages,
        Page $page,
        MatchedRoute $route,
        Request $request,
        ?ActionResult $destination = null
    ): Response {
        $url = $destination === null ? $page->url() : ($destination->location ?? $request->getRequestUri());
        // URI bindings can change route parameters while keeping the same Page.
        if ($request->headers()->get("X-Requested-With") === "Atom"
            && ($destination === null || parse_url($url, PHP_URL_PATH) === $request->getPath())) {
            $html = $this->renderer($pages)->renderUpdated($page, $url, $route, $request);

            return $html instanceof Response ? $html : (new Response())
                ->content((string) $html)->header("X-Atom-Uri", $url)->header("Cache-Control", "no-store");
        }

        $flash = new PageFlashStore($this->injector, $this->context);
        if ($destination === null) {
            $flash->store($page, $url);
        } else {
            $flash->storeForDestination($page, $url);
        }

        return (new Response())->redirect($url, HttpStatus::SeeOther)->header("Cache-Control", "no-store");
    }
}
