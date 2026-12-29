<?php

declare(strict_types=1);

namespace Atom\Laravel;

use Atom\Components\Components;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Render\ViewRenderer;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Factory;

final class AtomServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ViewRenderer::class, static function (): ViewRenderer {
            $registry = (new ComponentRegistry())->import(Components::definitions());
            foreach (config("atom.components", []) as $name => $class) {
                $registry->register($name, $class);
            }

            $directory = config("atom.component_directory");
            if ($directory !== null) {
                $registry->discover($directory);
            }

            return new ViewRenderer(components: $registry->seal());
        });
    }

    public function boot(): void
    {
        $this->callAfterResolving("view", static function (Factory $views): void {
            $views->addExtension("atom.html", "atom", static fn () => app(AtomEngine::class));
        });

        $this->callAfterResolving("blade.compiler", static function (BladeCompiler $blade): void {
            $blade->prepareStringsForCompilationUsing(AtomEngine::compileBlocks(...));
        });
    }
}
