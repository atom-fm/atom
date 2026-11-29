<?php

declare(strict_types=1);

namespace Showcase\Components;

use Atom\View\Component\TemplateComponent;

final class ReportDropdownExamples extends TemplateComponent
{
    public int $days = 7;
    public string $format = "CSV";
}
