<?php

declare(strict_types=1);

namespace Atom\Tests\Module;

use Atom\Api\ApiModelBuilder;
use Atom\Application;
use Atom\Console\BufferedConsoleOutput;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\Request;
use Atom\Integration\View\ViewServices;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Module\ModuleRegistry;
use Atom\Module\ModuleScope;
use Atom\Modules\Client\Client;
use Atom\Modules\Client\ClientScripts;
use Atom\Modules\ComponentStyles\ComponentStylesModule;
use Atom\Modules\DevReload\DevReloadModule;
use Atom\Modules\DevReload\DevReloadWatcher;
use Atom\Queue\JobDispatcherInterface;
use Atom\Queue\JobInterface;
use Atom\Queue\JobRegistry;
use Atom\Queue\QueueServices;
use Atom\Router\RouteEntry;
use Atom\Router\RouteMatcher;
use Atom\Scheduler\Schedule;
use Atom\Scheduler\ScheduleServices;
use Atom\Support\Paths;
use Atom\Tests\Page\PageFixtures\HelloPage;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use PHPUnit\Framework\TestCase;

final class ModuleTest extends TestCase
{
    protected function setUp(): void
    {
        Application::$app = null;
    }

    protected function tearDown(): void
    {
        Application::$app = null;
    }

    public function testModuleContextRegistersRoutesAndComponents(): void
    {
        $app = new ModuleTestApplication();
        $app->initialize();

        $app->registerModule(new TestModule());

        $route = $app->getRouter()->getRoutes()[0];
        $scope = $route->getMetadataOfType(ModuleScope::class);

        $this->assertSame("/module", $route->getFullPath());
        $this->assertInstanceOf(ModuleScope::class, $scope);
        $this->assertSame(TestComponent::class, $scope->components->get("TestComponent"));
        $this->assertTrue($scope->components->isSealed());
        $applicationComponents = $app->getInjector()->get(ComponentRegistry::class);
        $this->assertFalse($applicationComponents->has("TestComponent"));
        $applicationComponents->register("TestComponent", ApplicationTestComponent::class);
        $this->assertSame(ApplicationTestComponent::class, $applicationComponents->get("TestComponent"));
        $this->assertSame(TestComponent::class, $scope->components->get("TestComponent"));
        $this->assertSame("module-service", $app->getInjector()->get(TestModuleService::class)->name);
        $this->assertTrue($app->getInjector()->has(TestModuleService::class));

        $response = $app->handle(new Request("GET", "/module"));
        $this->assertSame(200, $response->getStatus());
        $this->assertSame(TestComponent::class, $response->getContent());

        $app->getRouter()->add(RouteEntry::get(
            "/application",
            static fn(ComponentRegistry $components): string => $components->get("TestComponent")
        ));
        $response = $app->handle(new Request("GET", "/application"));
        $this->assertSame(200, $response->getStatus());
        $this->assertSame(ApplicationTestComponent::class, $response->getContent());
    }

    public function testModuleContextRegistersResources(): void
    {
        $directory = $this->tempDirectory();
        file_put_contents($directory . DIRECTORY_SEPARATOR . "module.css", "body { color: red; }");

        $app = new ModuleTestApplication();
        $app->initialize();

        $context = new ModuleContext(
            $app->getRouter(),
            $app->getInjector(),
            $app->getInjector()->get(ComponentRegistry::class),
            "/dev"
        );
        $entries = $context->resources("/resources", $directory);

        $this->assertCount(1, $entries);
        $this->assertSame("/dev/resources/{path*}", $entries[0]->getFullPath());
        $this->assertSame($entries, $context->resources("/resources", $directory));

        $match = (new RouteMatcher($app->getRouter()))->match("GET", "/dev/resources/module.css");
        $this->assertTrue($match->isFound());
        $this->assertSame(["path" => "module.css"], $match->matchedRoute->getRouteParams());

        $response = $app->handle(new Request("GET", "/dev/resources/module.css"));

        $this->assertSame(200, $response->getStatus());
        $this->assertSame("text/css; charset=utf-8", $response->headers()->get("Content-Type"));
        $this->assertSame("body { color: red; }", $response->getContent());

        file_put_contents($directory . DIRECTORY_SEPARATOR . "module.mjs", "export default 42;");
        $script = $app->handle(new Request("GET", "/dev/resources/module.mjs"));
        self::assertSame("application/javascript; charset=utf-8", $script->headers()->get("Content-Type"));
        self::assertSame("export default 42;", $script->getContent());

        file_put_contents($directory . DIRECTORY_SEPARATOR . "literal%20name.css", "literal");
        $literal = $app->handle(new Request("GET", "/dev/resources/literal%2520name.css"));
        $this->assertSame("literal", $literal->getContent());

        $missing = $app->handle(new Request("GET", "/dev/resources/missing.css"));
        $this->assertSame(404, $missing->getStatus());
        $this->assertSame("Not Found", $missing->getContent());
    }

    public function testModuleContextBuildsMountedPaths(): void
    {
        $app = new ModuleTestApplication();
        $app->initialize();

        $context = new ModuleContext(
            $app->getRouter(),
            $app->getInjector(),
            $app->getInjector()->get(ComponentRegistry::class),
            "/tools/blog"
        );

        $this->assertSame("/tools/blog", $context->mountedPath());
        $this->assertSame("/tools/blog/resources/app.css", $context->mountedPath("/resources/app.css"));
        $this->assertSame("/tools/blog/resources", $context->resourcePath());
        $this->assertSame("/tools/blog/assets/app.css", $context->resourcePath("/assets", "app.css"));
        $this->assertSame("/", $context->root()->mountedPath());
        $this->assertSame("/resources/app.css", $context->root()->resourcePath("/resources", "app.css"));
        $this->assertSame("/tools/blog/0", $context->resourcePath(" / ", " /0/ "));
        $this->assertSame("/tools/blog/assets/img/logo.svg", $context->withBasePath(" /tools/blog/ ")->resourcePath("/assets/", "/img/logo.svg/"));
        $this->assertSame("/", $context->root()->resourcePath("/", ""));
    }

    public function testClientModuleRegistersOnlyBrowserResources(): void
    {
        $app = new ModuleTestApplication();
        $app->initialize();

        $app->registerModule(Client::module());

        $this->assertTrue(
            (new RouteMatcher($app->getRouter()))->match("GET", "/atom/client/resources/atom.js")->isFound()
        );
        $this->assertSame(
            ClientScripts::class,
            $app->getInjector()->get(ComponentRegistry::class)->get("ClientScripts")
        );
        $this->assertFalse($app->getInjector()->get(ComponentRegistry::class)->has("Button"));
    }

    public function testStyleBuildRejectsAnOutputOptionWithoutAPath(): void
    {
        $app = new ModuleTestApplication();
        $app->initialize();
        $console = $app->getConsole();
        $directory = $this->tempDirectory();
        $previous = getcwd();
        chdir($directory);
        try {
            foreach (["--output", "--output=", "--output=   "] as $option) {
                $output = new BufferedConsoleOutput();
                self::assertSame(1, $console->run(["atom", "styles:build", $option], $output));
                self::assertStringContainsString("Specify a file path", $output->errors());
                self::assertFileDoesNotExist($directory . "/1");
            }
        } finally {
            chdir($previous);
            if (is_file($directory . "/1")) {
                unlink($directory . "/1");
            }
            rmdir($directory);
        }
    }

    public function testComponentStylesModuleServesTheSameStylesheetAsTheBuildCommand(): void
    {
        $app = new ModuleTestApplication();
        $app->initialize();
        $console = $app->getConsole();
        $this->assertTrue($console->commands()->has("styles:build"));
        $path = "/assets/components.css";

        $app->registerModule(new ComponentStylesModule());
        $this->assertSame(404, $app->handle(new Request("GET", $path))->getStatus());

        $app->registerModule(new ComponentStylesModule(development: true));
        $response = $app->handle(new Request("GET", $path));

        $this->assertSame(200, $response->getStatus());
        $this->assertSame("text/css; charset=utf-8", $response->headers()->get("Content-Type"));
        $this->assertSame("no-cache", $response->headers()->get("Cache-Control"));

        $directory = $this->tempDirectory();
        $destination = $directory . "/components.css";
        $output = new BufferedConsoleOutput();
        try {
            $code = $console->run(["atom", "styles:build", "--output={$destination}"], $output);

            $this->assertSame(0, $code, $output->errors());
            $this->assertFileExists($destination);
            $this->assertSame($response->getContent(), file_get_contents($destination));
        } finally {
            if (is_file($destination)) {
                unlink($destination);
            }
            rmdir($directory);
        }
    }

    public function testDevReloadModuleRegistersVersionEndpointAndResources(): void
    {
        $directory = $this->tempDirectory();
        file_put_contents($directory . DIRECTORY_SEPARATOR . "page.atom.html", "<p>Hello</p>");

        $app = new ModuleTestApplication();
        $app->initialize();
        $app->getPaths()->alias("watched", $directory);

        $app->registerModule(new DevReloadModule(["@watched"]), "/atom/dev");

        $endpoints = (new ApiModelBuilder())->describe($app->getRouter(), "/atom/dev")->endpoints;
        $this->assertCount(1, $endpoints);
        $this->assertSame(["GET"], $endpoints[0]->methods);
        $this->assertSame("/atom/dev/reload-version", $endpoints[0]->path);

        $version = $app->handle(new Request("GET", "/atom/dev/reload-version"));
        $script = $app->handle(new Request("GET", "/atom/dev/resources/reload.js"));

        $this->assertSame(200, $version->getStatus());
        $this->assertSame("application/json", $version->headers()->get("Content-Type"));
        $this->assertSame("no-store", $version->headers()->get("Cache-Control"));
        $watcher = new DevReloadWatcher($app->getPaths());
        $this->assertSame(
            ["version" => $watcher->version(["@watched"])],
            json_decode($version->getContent(), true, flags: JSON_THROW_ON_ERROR)
        );
        $this->assertSame(200, $script->getStatus());
        $this->assertSame("application/javascript; charset=utf-8", $script->headers()->get("Content-Type"));
        $this->assertStringContainsString("window.location.reload()", $script->getContent());
    }

    public function testDevReloadIgnoresOnlyDirectoriesBelowTheWatchRoot(): void
    {
        $root = $this->tempDirectory();
        $source = $root . "/var/www/vendor/atom-fm/framework/src";
        mkdir($source . "/vendor", 0777, true);
        $watcher = new DevReloadWatcher(new Paths($root));
        $paths = ["@root/var/www/vendor/atom-fm/framework/src"];
        $before = $watcher->version($paths);

        file_put_contents($source . "/vendor/ignored.php", "<?php");
        self::assertSame($before, $watcher->version($paths));

        file_put_contents($source . "/Application.php", "<?php");
        self::assertNotSame($before, $watcher->version($paths));
    }

    public function testDevReloadWatchesJavaScriptModulesByDefault(): void
    {
        $root = $this->tempDirectory();
        $watcher = new DevReloadWatcher(new Paths($root));
        $before = $watcher->version(["@root"]);
        file_put_contents($root . "/module.mjs", "export default 42;");
        self::assertNotSame($before, $watcher->version(["@root"]));
    }

    public function testDevReloadWatcherVersionChangesWhenWatchedFilesChange(): void
    {
        $directory = $this->tempDirectory();
        $file = $directory . DIRECTORY_SEPARATOR . "page.atom.html";
        file_put_contents($file, "<p>Before</p>");

        $paths = new Paths();
        $paths->alias("watched", $directory);
        $watcher = new DevReloadWatcher($paths);
        $before = $watcher->version(["@watched"]);

        sleep(1);
        file_put_contents($file, "<p>After</p>");

        $this->assertNotSame($before, $watcher->version(["@watched"]));
    }

    public function testModuleContextRegistersPagesUnderBasePath(): void
    {
        $app = new ModuleTestApplication();
        $app->initialize();

        $context = new ModuleContext(
            $app->getRouter(),
            $app->getInjector(),
            $app->getInjector()->get(ComponentRegistry::class),
            "/dev"
        );

        $entries = $context->pages(__DIR__ . "/../Page/PageFixtures", [
            \Atom\Security\CsrfMiddleware::class,
        ]);
        $match = (new RouteMatcher($app->getRouter()))->match("GET", "/dev/hello-page");

        $this->assertCount(1, $entries);
        $this->assertTrue($match->isFound());
        $this->assertSame(HelloPage::class, $entries[0]->getMetadataOfType(\Atom\Page\PageRouteMetadata::class)?->pageClass);
        $this->assertSame([\Atom\Security\CsrfMiddleware::class], $entries[0]->getOwnMiddlewares());
    }

    public function testApplicationRegistersModulesFromHookBeforeBootstrap(): void
    {
        $app = new HookModuleApplication();
        $app->initialize();

        $this->assertSame("module-service", $app->moduleServiceName);
        $this->assertSame("/hook/module", $app->getRouter()->getRoutes()[0]->getFullPath());
        $this->assertCount(1, $app->getModules()->all());
        $this->assertInstanceOf(MountedTestModule::class, $app->getModules()->all()[0]->module);
    }

    public function testInstalledModuleContributesConsoleCommands(): void
    {
        $app = new ModuleCommandTestApplication();
        $app->initialize();
        $output = new BufferedConsoleOutput();

        $code = $app->getConsole()->run(["atom", "module:hello", "Edin"], $output);

        $this->assertTrue($app->getConsole()->commands()->has("module:hello"));
        $this->assertSame(0, $code);
        $this->assertSame("Hello Edin from module" . PHP_EOL, $output->output());
    }

    public function testInstalledModuleRegistersJobsInSharedRegistry(): void
    {
        ModuleFixtureJob::$handled = false;
        $app = new ModuleJobTestApplication();
        $app->initialize();

        $registry = $app->getInjector()->get(JobRegistry::class);
        $this->assertSame(ModuleFixtureJob::class, $registry->resolve("module.fixture"));

        $app->getInjector()
            ->get(JobDispatcherInterface::class)
            ->dispatch(new ModuleFixtureJob());

        $this->assertTrue(ModuleFixtureJob::$handled);
    }

    public function testInstalledModuleContributesScheduledTasks(): void
    {
        $app = new ModuleScheduleTestApplication();
        $app->initialize();

        $tasks = $app->getInjector()->get(Schedule::class)->tasks();
        $this->assertCount(1, $tasks);
        $this->assertSame("module:cleanup", $tasks[0]->summary());
        $this->assertSame("0 0 * * *", $tasks[0]->expression());
    }

    private function tempDirectory(): string
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "atom_module_" . uniqid();
        mkdir($directory, 0777, true);

        return $directory;
    }
}

final class TestModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->bind(TestModuleService::class)->toSelf()->singleton();
        $context->route(RouteEntry::get(
            "/module",
            static function (ModuleScope $scope, ComponentRegistry $components): string {
                if ($scope->components !== $components) {
                    throw new \LogicException("Expected the component registry from the route's module scope.");
                }

                return $components->get("TestComponent");
            }
        ));
        $context->component("TestComponent", TestComponent::class);
    }
}

final readonly class TestModuleService
{
    public string $name;

    public function __construct()
    {
        $this->name = "module-service";
    }
}

final class TestComponent implements ComponentInterface
{
    public function render(): string
    {
        return "";
    }
}

final class ApplicationTestComponent implements ComponentInterface
{
    public function render(): string
    {
        return "";
    }
}

final class ModuleTestApplication extends Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(ViewServices::class);
    }

    protected function bootstrap(Injector $injector): void
    {
    }
}

final class HookModuleApplication extends Application
{
    public ?string $moduleServiceName = null;

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new MountedTestModule(), "/hook");
    }

    protected function bootstrap(Injector $injector): void
    {
        $this->moduleServiceName = $injector->get(TestModuleService::class)->name;
    }
}

final class ModuleCommandTestApplication extends Application
{
    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new ModuleCommandTestModule());
    }
}

final readonly class ModuleCommandTestModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->commands(
            __DIR__ . "/Fixtures/Commands",
            "Atom\\Tests\\Module\\Fixtures\\Commands"
        );
    }
}

final class ModuleJobTestApplication extends Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(QueueServices::class);
    }

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new ModuleJobTestModule());
    }
}

final readonly class ModuleJobTestModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->jobs(ModuleFixtureJob::class);
    }
}

final class ModuleFixtureJob implements JobInterface
{
    public static bool $handled = false;

    public static function type(): string
    {
        return "module.fixture";
    }

    public function payload(): array
    {
        return [];
    }

    public static function fromPayload(array $payload): self
    {
        return new self();
    }

    public function handle(): void
    {
        self::$handled = true;
    }
}

final class ModuleScheduleTestApplication extends Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(ScheduleServices::class);
    }

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new ModuleScheduleTestModule());
    }
}

final readonly class ModuleScheduleTestModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->schedule(static function (Schedule $schedule): void {
            $schedule->command("module:cleanup")->daily();
        });
    }
}

final class MountedTestModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->bind(TestModuleService::class)->toSelf()->singleton();
        $context->route(RouteEntry::get($context->mountedPath("/module"), fn(): string => "module"));
    }
}
