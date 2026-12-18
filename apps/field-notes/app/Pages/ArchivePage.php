<?php

declare(strict_types=1);

namespace FieldNotes\Pages;

use Atom\Page\Page;
use Atom\Page\PageRoute;
use Atom\Session\SessionInterface;
use FieldNotes\Layout;

#[PageRoute("/archive")]
final class ArchivePage extends Page
{
    public ?string $layout = Layout::class;
    public string $title = "Archive";
    /** @var list<string> */
    public array $notes = [];

    public function get(SessionInterface $session): void
    {
        $this->notes = $session->get("field-notes.entries", []);
    }
}
