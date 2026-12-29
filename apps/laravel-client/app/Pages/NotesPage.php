<?php

declare(strict_types=1);

namespace App\Pages;

use Atom\Laravel\Page;
use Atom\Page\PageAction;
use Atom\Page\Uri;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class NotesPage extends Page
{
    public const string TEMPLATE = "notes";

    public readonly NoteForm $form;

    public function __construct(
        private readonly Request $request,
        #[Uri] public readonly bool $archive = false,
    ) {
        $this->form = new NoteForm($request);
    }

    #[PageAction]
    public function save(): ?RedirectResponse
    {
        return $this->form->submit(true);
    }

    protected function viewData(): array
    {
        if ($this->form->status === 422) {
            $this->status = 422;
        }
        return [
            "title" => $this->archive ? "Archive" : "Field notes",
            "note" => $this->form->note,
            "validation" => $this->form->validation,
            "notes" => $this->request->session()->get("notes", []),
        ];
    }
}
