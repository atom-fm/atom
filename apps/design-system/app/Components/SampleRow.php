<?php

declare(strict_types=1);

namespace DesignSystem\Components;

use Atom\View\Component\TemplateComponent;
use Atom\View\Component\TemplateFragment;

final class SampleRow extends TemplateComponent
{
    public ?string $id = null;

    public string $title = "";

    public bool $showSource = false;

    public ?TemplateFragment $content = null;
}
