<?php

declare(strict_types=1);

namespace App\Pages;

use App\Notes\NotesSession;
use Atom\Page\PageAction;
use Atom\Slim\Page;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class FieldNotesPage extends Page
{
    public const string TEMPLATE = "FieldNotes";
    public readonly NoteForm $form;

    public function __construct(
        NotesSession $session,
        ServerRequestInterface $request,
        ResponseInterface $response,
    ) {
        $this->form = new NoteForm($session, $request, $response);
    }

    #[PageAction]
    public function save(): ?ResponseInterface
    {
        return $this->form->submit(true);
    }

    public function viewData(): array
    {
        if ($this->form->status === 422) {
            $this->status = 422;
        }
        return [
            "note" => $this->form->note,
            "error" => $this->status === 403 ? "Your session expired. Please try again." : $this->form->error,
        ];
    }
}
