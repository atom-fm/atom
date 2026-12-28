<?php

declare(strict_types=1);

namespace Atom\Tests\Module\Fixtures\Errors;

use Atom\Modules\ErrorPages\StatusPage;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class ErrorLayout extends TemplateComponent
{
    public StatusPage $page;
    public Fragment|TemplateFragment|null $content = null;
}
