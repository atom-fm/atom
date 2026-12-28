<?php

declare(strict_types=1);

namespace App\Pages;

use App\Layout;
use App\Notes;
use Atom\Page\Page;
use Atom\Page\PageRoute;

#[PageRoute("/notes/{slug}")]
final class NotePage extends Page
{
    public ?string $layout = Layout::class;
    public string $title;
    public string $body;

    public function get(string $slug): void
    {
        $note = Notes::ALL[$slug] ?? $this->notFound("Note not found.");
        $this->title = $note["title"];
        $this->body = $note["body"];
    }
}
