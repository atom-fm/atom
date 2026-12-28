<?php

declare(strict_types=1);

namespace Atom\Tests\Mail\Fixtures;

use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;

final class MailLayout extends TemplateComponent
{
    public ?Fragment $content = null;
}
