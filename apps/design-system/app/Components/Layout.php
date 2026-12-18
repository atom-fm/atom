<?php

declare(strict_types=1);

namespace DesignSystem\Components;

use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;
use DesignSystem\Pages\AppPage;

final class Layout extends TemplateComponent
{
    public AppPage $page;

    public Fragment|TemplateFragment|null $content = null;
}
