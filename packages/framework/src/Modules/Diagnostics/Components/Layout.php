<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Components;

use Atom\Modules\Client\Client;
use Atom\Modules\Diagnostics\Pages\DiagnosticsPage;
use Atom\Modules\Tabler\Tabler;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class Layout extends TemplateComponent
{
    public DiagnosticsPage $page;
    public Fragment|TemplateFragment|null $content = null;
    public string $tabler { get => $this->page->appBase . Tabler::STYLESHEET; }
    public string $clientPath { get => $this->page->appBase . Client::DEFAULT_RESOURCE_PATH; }
}
