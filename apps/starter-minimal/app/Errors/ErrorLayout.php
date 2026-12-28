<?php

declare(strict_types=1);

namespace App\Errors;

use Atom\Modules\ErrorPages\StatusPage;
use Atom\Modules\Tabler\Tabler;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class ErrorLayout extends TemplateComponent
{
    public StatusPage $page;
    public Fragment|TemplateFragment|null $content = null;
    public string $stylesheet = Tabler::STYLESHEET;
}
