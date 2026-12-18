<?php

declare(strict_types=1);

namespace Showcase;

use Atom\Components\Components;
use Atom\Config\Env;
use Atom\Di\ServiceProviderRegistry;
use Atom\Integration\View\ComponentModule;
use Atom\Lucide\LucideServiceProvider;
use Atom\Module\ModuleRegistry;
use Atom\Modules\Client\Client;
use Atom\Modules\DevReload\DevReloadModule;
use Atom\Modules\Icons\IconServices;
use Atom\Page\PageRegistry;
use Atom\Page\PageServices;
use Atom\View\Component\ComponentRegistry;
use Showcase\Components\AuthenticationPreview;
use Showcase\Components\ComponentExample;
use Showcase\Components\ErrorPreview;
use Showcase\Components\ListExamples;
use Showcase\Components\ReportContributorsTable;
use Showcase\Components\ReportDropdownExamples;
use Showcase\Components\ReportModalExamples;
use Showcase\Components\ShowcasePageHeader;
use Showcase\Components\SupportWorkspace;
use Showcase\Components\TypographyExamples;

final class Application extends \Atom\Application
{
    protected function rootPath(): string
    {
        return dirname(__DIR__);
    }

    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers
            ->add(PageServices::class)
            ->add(IconServices::class)
            ->add(LucideServiceProvider::class);
    }

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(Client::module());
        $modules->add(new ComponentModule(
            Components::definitions(),
            Components::resourceDirectory(),
            Components::DEFAULT_RESOURCE_PATH
        ));
        if (Env::string("APP_ENV", "local") === "local") {
            $modules->add(new DevReloadModule([
                "@root/app",
                "@root/public",
                "@root/../../packages/framework/src",
                "@root/../../packages/view/src",
                "@root/../../packages/di/src",
                "@root/../../packages/profiler/src",
                "@root/../../packages/components/src",
                "@root/../../packages/validation/src",
            ]), "/atom/dev");
        }
    }

    protected function pages(PageRegistry $pages): void
    {
        $pages->directory("@app/Pages");
    }

    protected function components(ComponentRegistry $components): void
    {
        $components->register("AuthenticationPreview", AuthenticationPreview::class);
        $components->register("ComponentExample", ComponentExample::class);
        $components->register("ErrorPreview", ErrorPreview::class);
        $components->register("ListExamples", ListExamples::class);
        $components->register("ReportContributorsTable", ReportContributorsTable::class);
        $components->register("ReportDropdownExamples", ReportDropdownExamples::class);
        $components->register("ReportModalExamples", ReportModalExamples::class);
        $components->register("ShowcasePageHeader", ShowcasePageHeader::class);
        $components->register("SupportWorkspace", SupportWorkspace::class);
        $components->register("TypographyExamples", TypographyExamples::class);
    }
}
