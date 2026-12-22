<?php

declare(strict_types=1);

namespace Atom\Modules\Diagnostics\Components;

use Atom\Modules\Diagnostics\Pages\HistoryPage;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class Filters extends TemplateComponent
{
    public HistoryPage $page;
    public string $variant = "text-filters";
    public Fragment|TemplateFragment|null $content = null;
}
