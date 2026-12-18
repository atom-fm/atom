<?php

declare(strict_types=1);

namespace DesignSystem\Components;

use Atom\View\Component\TemplateFragment;
use Atom\View\Component\TemplateComponent;

final class SampleSection extends TemplateComponent
{
    public ?string $id = null;

    public string $title = "";

    public bool $showSource = false;

    public ?TemplateFragment $content = null;
}
