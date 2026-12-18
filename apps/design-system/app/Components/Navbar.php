<?php

declare(strict_types=1);

namespace DesignSystem\Components;

use Atom\View\Component\Fragment;
use Atom\View\Component\TemplateComponent;

final class Navbar extends TemplateComponent
{
    public ?string $id = null;

    public ?string $width = null;

    public ?string $position = null;

    public ?Fragment $content = null;
}
