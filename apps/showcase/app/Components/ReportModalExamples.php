<?php

declare(strict_types=1);

namespace Showcase\Components;

use Atom\Components\DialogModel;
use Atom\View\Component\TemplateComponent;

final class ReportModalExamples extends TemplateComponent
{
    public DialogModel $previewDialog;
    public DialogModel $successDialog;
}
