<?php

declare(strict_types=1);

namespace DesignSystem;

use Atom\Di\ServiceProviderRegistry;
use Atom\Module\ModuleRegistry;
use Atom\Modules\DevReload\DevReloadModule;
use Atom\Page\PageRegistry;
use Atom\Page\PageServices;
use Atom\View\Component\ComponentRegistry;
use DesignSystem\Components\Navbar;
use DesignSystem\Components\SampleRow;
use DesignSystem\Components\SampleSection;
use DesignSystem\Components\SampleSource;

final class Application extends \Atom\Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(PageServices::class);
    }

    protected function rootPath(): string
    {
        return dirname(__DIR__);
    }

    protected function components(ComponentRegistry $components): void
    {
        $components->register("Navbar", Navbar::class);
        $components->register("SampleRow", SampleRow::class);
        $components->register("SampleSection", SampleSection::class);
        $components->register("SampleSource", SampleSource::class);
    }

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new DevReloadModule(["@root/app", "@root/public"]), "/atom/dev");
    }

    protected function pages(PageRegistry $pages): void
    {
        $pages->directory("@app/Pages");
    }
}
