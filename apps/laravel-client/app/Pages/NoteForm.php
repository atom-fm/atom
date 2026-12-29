<?php

declare(strict_types=1);

namespace App\Pages;

use Atom\Page\PageAction;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator as Validation;

final class NoteForm
{
    public ?Validator $validation = null;
    public string $note = "";
    public int $status = 200;

    public function __construct(
        private readonly Request $request,
    ) {}

    #[PageAction]
    public function submit(bool $commit): ?RedirectResponse
    {
        $this->validation = Validation::make($this->request->post(), [
            "note" => ["required", "string", "min:3"],
        ], ["note.min" => "Enter at least 3 characters."]);

        $note = $this->request->post("note");
        $this->note = is_string($note) ? $note : "";
        if ($this->validation->fails()) {
            $this->status = 422;
            return null;
        }

        if (!$commit) {
            return null;
        }

        $session = $this->request->session();
        $session->push("notes", $this->validation->validated()["note"]);
        return redirect()->route("archive", [], 303)->with("savedNotice", "saved-note-" . count($session->get("notes")));
    }
}
