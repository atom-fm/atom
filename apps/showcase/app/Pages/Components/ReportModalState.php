<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Components\DialogModel;
use Atom\Page\PageAction;
use Atom\Page\State;

trait ReportModalState
{
    #[State]
    public DialogModel $previewDialog;

    #[State]
    public DialogModel $successDialog;

    protected function initializeReportModals(): void
    {
        $this->previewDialog = new DialogModel();
        $this->successDialog = new DialogModel();
    }

    #[PageAction]
    public function confirmPreview(): void
    {
        $this->previewDialog->close();
        $this->successDialog->open();
    }
}
