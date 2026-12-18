<?php

declare(strict_types=1);

namespace Atom\Tests\Console;

use Atom\Application;
use Atom\Console\BufferedConsoleOutput;
use Atom\Di\ServiceProviderRegistry;
use Atom\Integration\View\ViewServices;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Module\ModuleRegistry;
use Atom\Router\Route;
use PHPUnit\Framework\TestCase;

final class InspectionCommandsTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
    }

    public function testModulesShowEachMountOnceIncludingDirectRegistrations(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(ViewServices::class);
            }

            protected function modules(ModuleRegistry $modules): void
            {
                $modules->add(new InspectionModule());
            }
        };
        $app->initialize();
        $app->registerModule(new InspectionModule(), "admin/");
        $output = new BufferedConsoleOutput();
        self::assertSame(0, $app->getConsole()->run(["atom", "modules:list"], $output), $output->errors());
        self::assertSame([
            "MODULE BASE PATH",
            InspectionModule::class . " /",
            InspectionModule::class . " /admin",
        ], explode(PHP_EOL, trim(preg_replace('/ +/', ' ', $output->output()))));
    }

    public function testListsBindingMetadataWithoutResolvingOrExposingValues(): void
    {
        $app = new Application();
        $app->initialize();
        $bindings = $app->getBindings();
        $bindings->value("demo.secret", "sensitive");
        $bindings->type("demo.type", InspectionModule::class)->scoped();
        $bindings->factory("demo.lazy", static fn() => self::fail("Factory invoked"))->singleton();
        $bindings->existing("demo.alias", "demo.lazy");
        $output = new BufferedConsoleOutput();
        $code = $app->getConsole()->run(["atom", "services:list", "--filter=DEMO."], $output);
        self::assertSame(0, $code, $output->errors());
        self::assertSame([
            "SERVICE KIND LIFETIME TARGET",
            "demo.alias Existing demo.lazy",
            "demo.lazy Factory Singleton",
            "demo.secret Value Singleton string",
            "demo.type Type Scoped " . InspectionModule::class,
        ], explode(PHP_EOL, trim(preg_replace('/ +/', ' ', $output->output()))));
    }

    public function testEmptyListsAreSuccessful(): void
    {
        $app = new Application();
        $app->initialize();
        $console = $app->getConsole();
        $output = new BufferedConsoleOutput();
        self::assertSame(0, $console->run(["atom", "modules:list"], $output));
        self::assertSame(0, $console->run(["atom", "services:list", "--filter=missing.service"], $output));
        self::assertSame("No modules registered." . PHP_EOL . "No services found." . PHP_EOL, $output->output());
    }
}

final class InspectionModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
    }
}
