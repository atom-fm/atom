<?php

declare(strict_types=1);

namespace FieldNotes;

use Atom\Page\Page;
use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class Layout extends TemplateComponent
{
    public Page $page;
    public Fragment|TemplateFragment|null $content = null;
}
