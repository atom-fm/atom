<?php

declare(strict_types=1);

namespace App\Components;

use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class Layout extends TemplateComponent
{
    public string $title = "";
    public ?TemplateFragment $content = null;
}
