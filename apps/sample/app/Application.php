<?php

declare(strict_types=1);

namespace App;

use App\Components\ConfirmDialog;
use App\Components\Table;
use App\Controllers\ApiController;
use Atom\Components\Components;
use Atom\Config\Env;
use Atom\Database\DatabaseServices;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderRegistry;
use Atom\Integration\View\ComponentModule;
use Atom\Module\ModuleRegistry;
use Atom\Modules\ApiExplorer\ApiExplorer;
use Atom\Modules\Client\Client;
use Atom\Modules\DevTools\DevTools;
use Atom\Modules\Diagnostics\Diagnostics;
use Atom\Page\PageRegistry;
use Atom\Page\PageServices;
use Atom\Router\Route;
use Atom\View\Component\ComponentRegistry;

final class Application extends \Atom\Application
{
    protected string $baseUrl = "";

    protected function rootPath(): string
    {
        return dirname(__DIR__);
    }

    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers
            ->add(PageServices::class)
            ->add(DatabaseServices::fromConfig($this->getConfig(), $this->getPaths()));
    }

    protected function modules(ModuleRegistry $modules): void
    {
        if (Env::bool("APP_DEBUG") && Env::bool("ATOM_DEVTOOLS")) {
            $modules->add(DevTools::module());
        }
        if (Env::bool("APP_DEBUG") && Env::bool("ATOM_DIAGNOSTICS")) {
            $modules->add(Diagnostics::module(), "/diagnostics");
        }

        $modules
            ->add(Client::module())
            ->add(new ComponentModule(
                Components::definitions(),
                Components::resourceDirectory(),
                Components::DEFAULT_RESOURCE_PATH
            ))
            ->add(ApiExplorer::module(), "/atom/api");
    }

    protected function pages(PageRegistry $pages): void
    {
        $pages->directory("@app/Pages");
    }

    protected function components(ComponentRegistry $components): void
    {
        $components
            ->register("Sample.Table", Table::class)
            ->register("ConfirmDialog", ConfirmDialog::class);
    }

    protected function bootstrap(Injector $injector): void
    {
        Route::attach(ApiController::class);
    }
}
