<?php

declare(strict_types=1);

namespace App\Mail;

use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;

final class EmailLayout extends TemplateComponent
{
    public ?Fragment $content = null;
}
