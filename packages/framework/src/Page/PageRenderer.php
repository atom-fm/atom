<?php

declare(strict_types=1);

namespace Atom\Page;

use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Http\Request;
use Atom\Module\ModuleScope;
use Atom\Application;
use Atom\Profiler\Profile;
use Atom\Profiler\Profiler;
use Atom\Router\MatchedRoute;
use Atom\View\Ast\AttributeNode;
use Atom\View\Ast\ElementNode;
use Atom\View\Ast\ExpressionNode;
use Atom\View\Ast\RawTextNode;
use Atom\View\Ast\TemplateNode;
use Atom\View\Html;
use Atom\View\TemplateCache;
use Atom\View\Parser\ViewParser;
use Atom\View\Render\ViewRenderer;

final readonly class PageRenderer
{
    private PageInitializer $initializer;

    public function __construct(
        private Injector $injector,
        private InjectionContext $context,
        private PageViewLocator $viewLocator = new PageViewLocator(),
        private ViewParser $parser = new ViewParser(),
        private TemplateCache $templates = new TemplateCache(),
        private ViewRenderer $renderer = new ViewRenderer(),
        private PageStateSerializerInterface $state = new JsonPageStateSerializer(),
        private PageInputHydratorInterface $input = new PageInputHydrator(),
        private PageConstructorParameterBinder $constructorParameters = new PageConstructorParameterBinder()
    ) {
        $this->initializer = new PageInitializer($injector, $context, $state, $input, $constructorParameters);
    }

    /**
     * @param class-string<Page> $pageClass
     */
    public function render(string $pageClass): mixed
    {
        return $this->measure("page.render", function () use ($pageClass): mixed {
            $request = $this->request();
            $route = $this->route();
            $state = $request?->post()->string("_state", $request->query()->string("_state"));
            if ($request !== null) {
                $state = (new PageStateTransport($this->injector, $this->context))->load($pageClass, $request, $state);
            }
            $page = $this->initializer->create($pageClass, $request, $route, $state);

            return $this->initializeAndRender($page, $request, $route);
        }, ["page" => $pageClass]);
    }

    /**
     * @template T
     * @param callable(): T $work
     * @param array<string, mixed> $metadata
     * @return T
     */
    private function measure(string $name, callable $work, array $metadata): mixed
    {
        if ($this->context->has(Profiler::class)) {
            return $this->context->get(Profiler::class)->measure($name, $work, $metadata);
        }
        // Standalone renderers can still use the profiler package's fallback.
        return Application::$app === null && class_exists(Profile::class)
            ? Profile::measure($name, $work, $metadata)
            : $work();
    }

    public function renderPage(Page $page, bool $invokeGet = true): mixed
    {
        if (!$invokeGet) {
            return $this->renderTemplate($page);
        }

        return $this->initializeAndRender($page, $this->request(), $this->route());
    }

    private function initializeAndRender(Page $page, ?Request $request, ?MatchedRoute $route): mixed
    {
        return $this->initializer->initialize($page, $request, $route)
            ?? $this->renderPrepared($page, $route?->getRouteParams() ?? []);
    }

    /** @param array<string, mixed> $routeParams */
    public function renderPrepared(Page $page, array $routeParams): mixed
    {
        $result = $this->measure("page.invoke.get", fn(): mixed => $this->invokeGet($page, $routeParams), ["page" => $page::class]);
        return $result ?? $this->renderTemplate($page);
    }

    private function renderTemplate(Page $page): string
    {
        $hasUriBindings = (new PageUri())->hasBindings($page);
        $request = $this->request();
        $requestUri = $request?->getMethod() === "GET" ? $request->getRequestUri() : null;
        if ($hasUriBindings || $requestUri !== null) {
            (new PageFlashStore($this->injector, $this->context))->restore($page, $hasUriBindings ? $page->url() : null, $requestUri);
        }

        $variables = [
            "this" => $page,
            "page" => $page,
            "currentPath" => $request?->getPath() ?? "",
        ];
        $renderer = $this->activeRenderer();

        $templatePath = $this->viewLocator->locate($page);
        $template = $this->templates->remember(
            $templatePath,
            fn(): TemplateNode => $this->measure(
                "view.parse",
                fn(): TemplateNode => $this->parser->parseFile($templatePath),
                ["page" => $page::class, "template" => $templatePath]
            )
        );
        $content = $this->measure(
            "view.render",
            fn(): string => $renderer->render($template, $variables),
            ["page" => $page::class, "template" => $templatePath]
        );

        $html = $this->measure(
            "page.layout",
            fn(): string => $this->renderLayout($renderer, $page, $content, $variables),
            ["page" => $page::class]
        );
        $token = $this->measure(
            "page.state",
            fn(): string => (new PageStateTransport($this->injector, $this->context))->capture($page, $this->request(), $this->state),
            ["page" => $page::class]
        );
        return $this->injectState($html, $token);
    }

    /** Render a fresh GET snapshot internally after a successful URI-state action. */
    public function renderUpdated(Page $page, string $url, MatchedRoute $route, Request $request): mixed
    {
        $navigation = PageNavigation::resolve($url, $route, $request);
        $renderer = new self(
            $this->injector,
            $navigation->createContext($this->context),
            $this->viewLocator,
            $this->parser,
            $this->templates,
            $this->renderer,
            $this->state,
            $this->input,
            $this->constructorParameters
        );
        $next = $renderer->initializer->create(
            $page::class,
            $navigation->request,
            $navigation->route,
            $this->state->serialize($page)
        );
        if ($page->hasFlash()) {
            $next->flash($page->flashMessage(), $page->flashVariant(), $page->flashTitle());
        }

        return $renderer->initializeAndRender($next, $navigation->request, $navigation->route);
    }

    /**
     * @param array<string, mixed> $variables
     */
    private function renderLayout(
        ViewRenderer $renderer,
        Page $page,
        string $content,
        array $variables
    ): string
    {
        $layout = $page->layout;
        if ($layout === null) {
            return $content;
        }

        return $renderer->render(new TemplateNode([
            new ElementNode($layout, [
                new AttributeNode("page", new ExpressionNode('$page')),
            ], [
                new RawTextNode($content),
            ]),
        ]), $variables);
    }

    private function invokeGet(Page $page, array $routeParams): mixed
    {
        if (!method_exists($page, "get")) {
            return null;
        }

        return $this->injector->invoke([$page, "get"], $routeParams, $this->context);
    }

    private function request(): ?Request
    {
        $request = $this->context->get(Request::class);
        return $request instanceof Request ? $request : null;
    }

    private function route(): ?MatchedRoute
    {
        $route = $this->context->get(MatchedRoute::class);
        return $route instanceof MatchedRoute ? $route : null;
    }

    private function injectState(string $html, string $state): string
    {
        if ($state === "") {
            return $html;
        }

        $meta = '<meta name="atom-state" content="' . Html::escape($state) . '">';

        if (str_contains($html, 'name="atom-state"')) {
            return preg_replace_callback('/<meta\s+name="atom-state"\s+content="[^"]*"\s*\/?>/i', static fn(): string => $meta, $html, 1) ?? $html;
        }

        $headEnd = stripos($html, "</head>");
        if ($headEnd !== false) {
            return substr_replace($html, "    {$meta}\n", $headEnd, 0);
        }

        return $meta . $html;
    }

    private function activeRenderer(): ViewRenderer
    {
        $route = $this->route();
        if ($route === null) {
            return $this->renderer;
        }

        $scope = $route->getRouteEntry()->getMetadataOfType(ModuleScope::class);

        return $scope instanceof ModuleScope
            ? $this->renderer->withComponents($scope->components)
            : $this->renderer;
    }
}
