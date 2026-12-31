<?php

declare(strict_types=1);

require dirname(__DIR__, 4) . "/vendor/autoload.php";

use Atom\Di\ServiceProviderRegistry;
use Atom\Page\PageRegistry;
use Atom\Page\PageServices;
use Atom\Session\SessionServices;

final class StateApplication extends \Atom\Application
{
    protected function rootPath(): string
    {
        return __DIR__;
    }

    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(PageServices::class)->add(SessionServices::class);
    }

    protected function pages(PageRegistry $pages): void
    {
        $pages->directory("@app/Pages");
    }
}

(new StateApplication())->run();
