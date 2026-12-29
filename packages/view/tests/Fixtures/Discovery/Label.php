<?php

declare(strict_types=1);

namespace Atom\Tests\View\Fixtures\Discovery;

use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class Label extends TemplateComponent
{
    public string $text;
    public ?TemplateFragment $content = null;
}
