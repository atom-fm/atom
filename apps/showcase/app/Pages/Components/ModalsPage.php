<?php

declare(strict_types=1);

namespace Showcase\Pages\Components;

use Atom\Components\DialogModel;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Page\State;
use Showcase\Pages\AppPage;

#[PageRoute("/components/modals", name: "showcase.components.modals")]
final class ModalsPage extends AppPage
{
    use ReportModalState;

    public string $title = "Modals - Atom Components";

    #[State]
    public DialogModel $detailsDialog;

    #[State]
    public DialogModel $warningDialog;

    #[State]
    public DialogModel $deleteDialog;

    #[State]
    public DialogModel $bodyOnlyDialog;

    #[State]
    public ?string $confirmationResult = null;

    public function __construct()
    {
        $this->initializeReportModals();
        $this->detailsDialog = new DialogModel();
        $this->warningDialog = new DialogModel();
        $this->deleteDialog = new DialogModel();
        $this->bodyOnlyDialog = new DialogModel();
    }

    #[PageAction]
    public function confirmDelete(): void
    {
        $id = $this->deleteDialog->value;
        if ($id === null) {
            return;
        }

        $this->deleteDialog->close();
        $this->confirmationResult = "Article {$id} deleted.";
    }
}
