<?php

declare(strict_types=1);

namespace FieldNotes\Pages;

use Atom\Hydrator\Attributes\FromBody;
use Atom\Page\ActionResult;
use Atom\Page\Page;
use Atom\Page\PageAction;
use Atom\Page\PageRoute;
use Atom\Session\SessionInterface;
use Atom\Validation\Rules\MinLength;
use Atom\Validation\Rules\Required;
use FieldNotes\Layout;

#[PageRoute("/")]
final class NotesPage extends Page
{
    public ?string $layout = Layout::class;
    public string $title = "Field notes";

    #[FromBody]
    #[Required("Enter at least 3 characters.")]
    #[MinLength(3, "Enter at least 3 characters.")]
    public string $note = "";

    #[PageAction]
    public function save(SessionInterface $session): ?ActionResult
    {
        $this->note = trim($this->note);
        if (!$this->validate()) {
            return null;
        }

        $notes = $session->get("field-notes.entries", []);
        $notes[] = $this->note;
        $session->put("field-notes.entries", $notes);
        return ActionResult::saved("Note saved.", "/archive");
    }
}
