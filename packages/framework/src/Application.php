<?php

declare(strict_types=1);

namespace Atom;

use Atom\Authorization\Gate;
use Atom\Config\Config;
use Atom\Config\Env;
use Atom\Config\Options;
use Atom\Cache\CacheInterface;
use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ProviderLifetime;
use Atom\Di\ServiceProviderRegistry;
use Atom\Di\TypeFactory;
use Atom\Di\TypeInfo;
use Atom\Dispatcher\Dispatcher;
use Atom\Dispatcher\DispatcherServices;
use Atom\Dispatcher\ResponseEmitter;
use Atom\Dispatcher\ResponseEmitterInterface;
use Atom\Console\ConsoleApplication;
use Atom\Console\ConsoleServices;
use Atom\Events\EventDispatcher;
use Atom\Events\EventRegistry;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Http\CookieJar;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Http\Response;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\MiddlewareRegistry;
use Atom\Logging\Log;
use Atom\Identity\AuthenticatorInterface;
use Atom\Dispatcher\MiddlewarePipeline;
use Atom\Dispatcher\ExceptionRenderingRequestHandler;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Module\ModuleRegistry;
use Atom\Module\ModuleScope;
use Atom\Modules\ComponentStyles\ComponentStylesServices;
use Atom\View\Icons\IconProviderInterface;
use Atom\View\Icons\IconRegistry;
use Atom\View\Style\ComponentStyleScanner;
use Atom\Page\PageRegistry;
use Atom\Publish\PublishServices;
use Atom\Queue\JobRegistry;
use Atom\Page\PageRouteRegistrar;
use Atom\Profiler\Profile;
use Atom\Profiler\Profiler;
use Atom\Router\MatchedRoute;
use Atom\Router\Route;
use Atom\Router\Router;
use Atom\Session\SessionInterface;
use Atom\Session\FlashBag;
use Atom\Scheduler\Schedule;
use Atom\Support\ClockServices;
use Atom\Support\Paths;
use Atom\View\Ast\TemplateNode;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use Atom\View\TemplateCache;
use Atom\View\Templates;
use Closure;
use Psr\Log\LoggerInterface;
use LogicException;
use RuntimeException;
use Throwable;

class Application
{
    public static ?Application $app = null;
    private ?Router $router;
    private ?string $entryFile = null;
    private ?ServiceProviderRegistry $providers = null;
    private ?Config $config = null;
    private ?Paths $paths = null;
    private ?ModuleRegistry $modules = null;
    private ?PageRegistry $pages = null;
    private ?Bootstrappers $bootstrappers = null;
    private ?MiddlewareRegistry $middlewares = null;
    private ?Profiler $bootstrapProfiler = null;
    private ?Bindings $bindings = null;
    private ?Injector $injector = null;
    private ?RequestScope $scope = null;
    private ?MatchedRoute $lastMatchedRoute = null;
    private readonly ApplicationLifecycle $lifecycle;
    private ApplicationState $state = ApplicationState::Created;
    protected string $baseUrl = "";

    public function __construct()
    {
        if (self::$app !== null) {
            throw new RuntimeException("Application was already initialized");
        }
        static::$app = $this;
        $this->lifecycle = new ApplicationLifecycle();
        $this->router = new Router();
        Route::setRouter($this->router);
        if (static::class === self::class) {
            $this->entryFile = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0]["file"] ?? null;
        }
        Log::resolveUsing(static function (): ?LoggerInterface {
            $injector = self::$app?->getInjector();

            return $injector?->has(LoggerInterface::class)
                ? $injector->get(LoggerInterface::class, self::$app?->scope?->context)
                : null;
        });
        Templates::resolveUsing(static function (): ?TemplateCache {
            $injector = self::$app?->injector;

            return $injector?->has(TemplateCache::class) ? $injector->get(TemplateCache::class) : null;
        });
    }

    final public function getProviders(): ServiceProviderRegistry
    {
        return $this->providers ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getConfig(): Config
    {
        return $this->config ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getPaths(): Paths
    {
        return $this->paths ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getBindings(): Bindings
    {
        return $this->bindings ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getModules(): ModuleRegistry
    {
        return $this->modules ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getPages(): PageRegistry
    {
        return $this->pages ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getBootstrappers(): Bootstrappers
    {
        return $this->bootstrappers ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getInjector(): Injector
    {
        return $this->injector ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function getProfiler(): Profiler
    {
        return $this->activeProfiler() ?? throw new RuntimeException("Profiling is disabled or the application has not been initialized.");
    }

    private function activeProfiler(): ?Profiler
    {
        return $this->scope->profiler ?? $this->bootstrapProfiler;
    }

    final public function getRouter(): Router
    {
        return $this->router ?? throw new LogicException("Application has terminated.");
    }

    final public function getCurrentRoute(): ?MatchedRoute
    {
        return $this->scope === null ? $this->lastMatchedRoute : $this->scope->getRoute();
    }

    final public function getState(): ApplicationState
    {
        return $this->state;
    }

    final public function getLifecycle(): ApplicationLifecycle
    {
        return $this->lifecycle;
    }

    final public function getRequestScope(): RequestScope
    {
        return $this->scope ?? throw new LogicException("No active request scope.");
    }

    final public function getRequest(): Request
    {
        return $this->getInjector()->get(Request::class, $this->scope?->context);
    }

    final public function getResponse(): Response
    {
        return $this->getInjector()->get(Response::class, $this->scope?->context);
    }

    final public function getSession(): SessionInterface
    {
        return $this->getInjector()->get(SessionInterface::class, $this->scope?->context);
    }

    final public function getAuthenticator(): AuthenticatorInterface
    {
        return $this->getInjector()->get(AuthenticatorInterface::class, $this->scope?->context);
    }

    final public function getGate(): Gate
    {
        return $this->getInjector()->get(Gate::class, $this->scope?->context);
    }

    final public function getCache(): CacheInterface
    {
        return $this->getInjector()->get(CacheInterface::class, $this->scope?->context);
    }

    final public function getFlash(): FlashBag
    {
        return $this->getInjector()->get(FlashBag::class, $this->scope?->context);
    }

    final public function getViewRenderer(): ViewRenderer
    {
        return $this->bindings?->has(ViewRenderer::class)
            ? $this->getInjector()->get(ViewRenderer::class, $this->scope?->context)
            : new ViewRenderer();
    }

    final public function getEventDispatcher(): EventDispatcher
    {
        return $this->getInjector()->get(EventDispatcher::class, $this->scope?->context);
    }

    final public function getDispatcher(): RequestHandlerInterface
    {
        return $this->getInjector()->get(Dispatcher::class, $this->scope?->context);
    }

    final public function getResponseEmitter(): ResponseEmitterInterface
    {
        return $this->getInjector()->get(ResponseEmitterInterface::class, $this->scope?->context);
    }

    final public function getConsole(): ConsoleApplication
    {
        return $this->getInjector()->get(ConsoleApplication::class);
    }

    final public function getMiddlewares(): MiddlewareRegistry
    {
        return $this->middlewares ?? throw new RuntimeException("Application has not been initialized.");
    }

    final public function registerModule(ModuleInterface $module, string $basePath = ""): void
    {
        $applicationComponents = $this->getInjector()->get(ComponentRegistry::class);
        $moduleComponents = new ComponentRegistry($applicationComponents);
        $scope = new ModuleScope($module, $basePath, $moduleComponents);

        $module->register(new ModuleContext(
            $this->getRouter(),
            $this->getInjector(),
            $moduleComponents,
            $basePath,
            $this->getBindings(),
            $this->getConfig(),
            $scope
        ));

        $this->getInjector()->get(ComponentStyleScanner::class)->addRegistry($moduleComponents);
        $moduleComponents->seal();
        $this->getModules()->recordMount($scope);
    }

    final protected function registerDefaultServices(ServiceProviderRegistry $providers): void
    {
        $providers
            ->add(ClockServices::class)
            ->add(DispatcherServices::class);

        if (PHP_SAPI === "cli") {
            $providers
                ->add(ConsoleServices::class)
                ->add(ComponentStylesServices::class)
                ->add(PublishServices::class);
        }
    }

    protected function services(ServiceProviderRegistry $providers): void
    {
    }

    protected function modules(ModuleRegistry $modules): void
    {
    }

    protected function components(ComponentRegistry $components): void
    {
    }

    protected function pages(PageRegistry $pages): void
    {
    }

    protected function middlewares(MiddlewareRegistry $middlewares): void
    {
    }

    protected function events(EventRegistry $events): void
    {
    }

    protected function jobs(JobRegistry $jobs): void
    {
    }

    protected function schedule(Schedule $schedule): void
    {
    }

    protected function configurePaths(Paths $paths): void
    {
    }

    protected function rootPath(): string
    {
        $file = $this->entryFile ?? (new \ReflectionClass($this))->getFileName();
        if ($file === false) {
            throw new RuntimeException("Cannot determine application root path.");
        }

        return dirname($file);
    }

    protected function configure(Config $config): void
    {
    }

    /**
     * @return list<string>
     */
    protected function environmentFiles(): array
    {
        return ["@root/.env"];
    }

    protected function bootstrap(Injector $injector): void
    {
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    final protected function path(string $path): string
    {
        return $this->getPaths()->resolve($path);
    }

    final public function initialize(): void
    {
        if ($this->state === ApplicationState::Ready) {
            return;
        }
        if ($this->state === ApplicationState::Failed) {
            $this->releaseServices();
            Route::setRouter($this->getRouter());
        } elseif ($this->state !== ApplicationState::Created) {
            throw new LogicException("Cannot initialize application in state " . $this->state->name . ".");
        }

        $span = null;
        $restoreRoutes = $this->getRouter()->registrationCheckpoint();
        $restoreHooks = $this->lifecycle->checkpoint();
        $this->state = ApplicationState::Initializing;
        try {
            $this->initializeEnvironment();
            if ($this->profilingEnabled() && class_exists(Profiler::class)) {
                $this->bootstrapProfiler = new Profiler();
                $span = $this->bootstrapProfiler->begin("app.initialize");
                Profile::resolveUsing(static fn(): ?Profiler => self::$app?->activeProfiler());
                Templates::instrumentComponentParsingUsing(
                    static fn(string $path, string $component, Closure $parse): TemplateNode =>
                        self::$app?->activeProfiler() === null ? $parse() : Profile::measure(
                            "view.parse", $parse, ["component" => $component, "template" => $path]
                        )
                );
            }
            $this->initializeConfiguration();
            $this->initializeServices($this->bootstrapProfiler);
            $this->registerApplicationHooks();
            $this->registerModules();
            $this->registerComponents();
            $this->middlewares($this->getMiddlewares());
            $this->registerPages();
            $this->runBootstrappers();
            $this->lifecycle->boot($this);
            $this->state = ApplicationState::Ready;
        } catch (Throwable $exception) {
            try {
                $this->terminateServices($restoreHooks);
            } finally {
                $this->injector = null;
                $restoreRoutes();
                $this->state = ApplicationState::Failed;
            }
            throw $exception;
        } finally {
            $span?->end();
        }
    }

    final public function shutdown(): void
    {
        if ($this->state === ApplicationState::Terminated || $this->state === ApplicationState::Terminating) {
            return;
        }
        if ($this->scope !== null || $this->state === ApplicationState::Initializing) {
            throw new LogicException("Cannot shut down while initializing or handling a request.");
        }

        $this->state = ApplicationState::Terminating;
        try {
            $this->terminateServices($this->lifecycle->shutdown(...));
        } finally {
            if (self::$app === $this) {
                Route::clearRouter($this->router);
                Templates::resolveUsing(null);
                Log::resolveUsing(null);
                self::$app = null;
            }
            $this->lastMatchedRoute = null;
            $this->router = null;
            $this->releaseServices();
            $this->state = ApplicationState::Terminated;
        }
    }

    /** @param Closure(Application): void $hooks */
    private function terminateServices(Closure $hooks): void
    {
        try {
            $hooks($this);
        } finally {
            $this->injector?->dispose();
        }
    }

    private function releaseServices(): void
    {
        if ($this->bootstrapProfiler !== null) {
            Profile::resolveUsing(null);
            $this->bootstrapProfiler = null;
        }
        $this->paths = null;
        $this->config = null;
        $this->providers = null;
        $this->bindings = null;
        $this->injector = null;
        $this->modules = null;
        $this->pages = null;
        $this->middlewares = null;
        $this->bootstrappers = null;
    }

    protected function profilingEnabled(): bool
    {
        return Env::bool("APP_PROFILER", !$this->isProduction());
    }

    private function isProduction(): bool
    {
        return in_array(Env::string("APP_ENV"), ["production", "prod"], true);
    }

    private function initializeEnvironment(): void
    {
        $root = $this->rootPath();
        $paths = new Paths($root);
        $paths
            ->alias("app", $root . "/app")
            ->alias("public", $root . "/public")
            ->alias("database", $root . "/app/Database")
            ->alias("migrations", $root . "/app/Database/Migrations")
            ->alias("seeders", $root . "/app/Database/Seeders");
        $this->paths = $paths;
        $this->configurePaths($paths);

        foreach ($this->environmentFiles() as $path) {
            Env::loadIfExists($paths->resolve($path));
        }
    }

    private function initializeConfiguration(): void
    {
        $config = Config::fromEnv();
        $this->config = $config;
        $this->configure($config);
    }

    private function initializeServices(?Profiler $profiler): void
    {
        $providers = ServiceProviderRegistry::create();
        $this->registerDefaultServices($providers);
        $this->services($providers);

        $bindings = $providers->bindings();
        $bindings->value(ApplicationLifecycle::class, $this->lifecycle);
        $bindings->factory(RequestScope::class, fn(): RequestScope => $this->getRequestScope())->scoped();
        $bindings->factory(RequestCleanup::class, fn(): RequestCleanup => $this->getRequestScope()->cleanup)->scoped();
        $bindings->value(Application::class, $this);
        $bindings->value(Router::class, $this->router);
        if ($profiler !== null) {
            $bindings->value(Profiler::class, $profiler);
        }
        $bindings->value(Paths::class, $this->getPaths());
        $bindings->value(Config::class, $this->getConfig());
        $bindings->addTypeFactory(TypeFactory::match(
            fn(TypeInfo $type): bool => $type->hasAttribute(Options::class),
            fn(string $className, Injector $injector, InjectionContext $context): object =>
                $injector->get(Config::class, $context)->options($className)
        ));
        if (static::class !== self::class) {
            $bindings->value(static::class, $this);
        }
        $bindings->value(ServiceProviderRegistry::class, $providers);
        $bindings->value(Bindings::class, $bindings);

        $this->providers = $providers;
        $this->bindings = $bindings;
        $this->modules = new ModuleRegistry();
        $this->pages = new PageRegistry();
        $this->bootstrappers = new Bootstrappers();
        $this->middlewares = new MiddlewareRegistry();
        $bindings->value(MiddlewareRegistry::class, $this->middlewares);
        $this->injector = new Injector($bindings);
    }

    private function registerApplicationHooks(): void
    {
        $injector = $this->getInjector();
        $bindings = $this->getBindings();
        $icons = null;
        foreach ($this->getProviders()->providers() as $provider) {
            if ($provider instanceof IconProviderInterface) {
                $provider->icons($icons ??= $injector->get(IconRegistry::class));
            }
        }

        if ($bindings->has(EventRegistry::class)) {
            $this->events($injector->get(EventRegistry::class));
        }
        if ($bindings->has(JobRegistry::class)) {
            $this->jobs($injector->get(JobRegistry::class));
        }
        if ($bindings->has(Schedule::class)) {
            $this->schedule($injector->get(Schedule::class));
        }
    }

    private function registerModules(): void
    {
        $modules = $this->getModules();
        $this->modules($modules);
        foreach ($modules->all() as $registration) {
            $this->registerModule($registration->module, $registration->basePath);
        }
    }

    private function registerComponents(): void
    {
        if (!$this->getBindings()->has(ComponentRegistry::class)) {
            return;
        }

        $injector = $this->getInjector();
        $components = $injector->get(ComponentRegistry::class);
        $this->components($components);
        $injector->get(ComponentStyleScanner::class)->addRegistry($components);
    }

    private function runBootstrappers(): void
    {
        $injector = $this->getInjector();
        $bootstrappers = $this->getBootstrappers();
        foreach ($this->getProviders()->providers() as $provider) {
            if ($provider instanceof BootstrapProviderInterface) {
                $provider->bootstrappers($bootstrappers);
            }
        }

        foreach ($bootstrappers->all() as $bootstrapper) {
            $bootstrapper->bootstrap($injector);
        }

        $this->bootstrap($injector);
    }

    private function registerPages(): void
    {
        $pages = $this->getPages();
        $this->pages($pages);
        $directories = $pages->directories();
        if ($directories === []) {
            return;
        }

        (new PageRouteRegistrar())->registerDirectories(
            $this->getRouter(),
            $directories,
            $this->getPaths(),
            useCache: PHP_SAPI !== "cli" && $this->isProduction()
        );
    }

    final public function handle(?Request $request = null): Response
    {
        return $this->processRequest($request, emit: false);
    }

    final public function run(?Request $request = null): Response
    {
        return $this->processRequest($request, emit: true);
    }

    private function processRequest(?Request $request, bool $emit): Response
    {
        $initializing = $this->state !== ApplicationState::Ready;
        try {
            $this->initialize();
        } catch (Throwable $exception) {
            if ($this->state !== ApplicationState::Failed) {
                throw $exception;
            }
            return $this->finishResponse($this->renderException($exception, $request ?? Request::fromGlobals()), $emit);
        }

        $profiler = $this->bootstrapProfiler === null ? null : new Profiler();
        $scope = new RequestScope($this->getInjector(), $request, $profiler, $this->scope);
        return $this->getInjector()->withContext($scope->context, function () use ($scope, $emit, $initializing): Response {
            $this->scope = $scope;
            try {
                $response = $this->handleRequest($scope);
                if ($scope->profiler !== null) {
                    $this->addProfilerHeaders($response, $scope->profiler, $initializing);
                }
                return $this->finishResponse($response, $emit);
            } finally {
                try {
                    if (!$scope->isNested()) {
                        $this->lastMatchedRoute = $scope->getRoute();
                    }
                    $scope->finish();
                } finally {
                    $this->scope = $scope->parent;
                }
            }
        });
    }

    private function handleRequest(RequestScope $scope): Response
    {
        $context = $scope->context;
        $profiler = $scope->profiler;
        try {
            $request = $this->getRequest();
            if (!$scope->isNested()) {
                $this->lifecycle->start($scope);
            }
            $response = $profiler === null
                ? $this->dispatchRequest($request, $context)
                : $profiler->measure("request.dispatch", fn(): Response => $this->dispatchRequest($request, $context));
        } catch (Throwable $exception) {
            $request ??= Request::fromGlobals();
            $response = $this->renderException($exception, $request);
        }

        try {
            $this->saveSession($context);
        } catch (Throwable $exception) {
            $response = $this->renderException($exception, $request);
        }

        $cookies = $this->getInjector()->get(CookieJar::class, $context);
        return $cookies instanceof CookieJar ? $cookies->apply($response) : $response;
    }

    private function dispatchRequest(Request $request, InjectionContext $context): Response
    {
        $definitions = $this->getMiddlewares()->all();
        if ($definitions === []) {
            return $this->getDispatcher()->handle($request);
        }

        $middlewares = MiddlewarePipeline::resolve($definitions, $this->getInjector(), $context);
        // Let outer middleware process the rendered error response.
        $handler = new ExceptionRenderingRequestHandler($this->getDispatcher(), $this->renderException(...));
        return MiddlewarePipeline::wrap($handler, $middlewares)->handle($request);
    }

    private function finishResponse(Response $response, bool $emit): Response
    {
        if ($emit) {
            $emitter = $this->injector === null ? new ResponseEmitter() : $this->getResponseEmitter();
            $emitter->emit($response);
        }

        return $response;
    }

    private function addProfilerHeaders(Response $response, Profiler $profiler, bool $initializing): void
    {
        if ($initializing && $this->bootstrapProfiler !== null) {
            $elapsed = $this->bootstrapProfiler->total("app.initialize");
            $response->header("X-Atom-Time-App-Initialize", number_format($elapsed, 2, ".", "") . "ms");
        }

        $response->header("X-Atom-Time", number_format($profiler->totalMs(), 2, ".", "") . "ms");

        foreach ($profiler->summary() as $summary) {
            $baseHeader = "X-Atom-Time-" . str_replace(".", "-", ucwords($summary->name, "."));
            $header = $baseHeader;
            for ($suffix = 2; $response->headers()->has($header); $suffix++) {
                $header = "{$baseHeader}-{$suffix}";
            }

            $value = number_format($summary->totalMs, 2, ".", "") . "ms";
            if ($summary->count > 1) {
                $value .= "; count=" . $summary->count;
            }

            $response->header($header, $value);
        }
    }

    private function saveSession(InjectionContext $context): void
    {
        $injector = $this->getInjector();
        // Saving must not instantiate an unused request-scoped session.
        if (!$context->has(SessionInterface::class)) {
            $binding = $this->getBindings()->providers()[SessionInterface::class] ?? null;
            if ($binding === null) {
                return;
            }
            if ($binding->lifetime === ProviderLifetime::Scoped && $context->scoped($injector, SessionInterface::class) === null) {
                return;
            }
        }

        $session = $injector->get(SessionInterface::class, $context);
        if ($session instanceof SessionInterface) {
            $session->save();
        }
    }

    private function renderException(Throwable $exception, Request $request): Response
    {
        try {
            if ($this->injector === null) {
                return $this->fallbackErrorResponse();
            }

            $handler = $this->injector->get(ErrorPageHandlerInterface::class, $this->scope?->context);
            if (!$handler instanceof ErrorPageHandlerInterface) {
                return $this->fallbackErrorResponse();
            }

            return $handler->forException($exception, $request);
        } catch (Throwable) {
            return $this->fallbackErrorResponse();
        }
    }

    private function fallbackErrorResponse(): Response
    {
        return (new Response())
            ->status(HttpStatus::InternalServerError)
            ->header("Content-Type", "text/plain; charset=utf-8")
            ->header("Cache-Control", "no-store")
            ->content(HttpStatus::InternalServerError->reasonPhrase());
    }
}
