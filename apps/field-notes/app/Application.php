<?php

declare(strict_types=1);

namespace FieldNotes;

use Atom\Components\Components;
use Atom\Di\ServiceProviderRegistry;
use Atom\Module\ModuleRegistry;
use Atom\Modules\Client\Client;
use Atom\Page\PageRegistry;
use Atom\Page\PageServices;
use Atom\Security\CsrfMiddleware;
use Atom\Security\SecurityServices;
use Atom\Session\SessionServices;
use Atom\View\Component\ComponentRegistry;

final class Application extends \Atom\Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers
            ->add(PageServices::class)
            ->add(SessionServices::class)
            ->add(SecurityServices::class);
    }

    protected function rootPath(): string
    {
        return dirname(__DIR__);
    }

    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(Client::module());
    }

    protected function components(ComponentRegistry $components): void
    {
        $components->import(Components::definitions());
    }

    protected function pages(PageRegistry $pages): void
    {
        $pages->directory("@app/Pages", middlewares: [CsrfMiddleware::class]);
    }
}
