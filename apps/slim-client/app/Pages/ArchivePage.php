<?php

declare(strict_types=1);

namespace App\Pages;

use App\Notes\NotesSession;
use Atom\Slim\Page;

final class ArchivePage extends Page
{
    public const string TEMPLATE = "Archive";

    public function __construct(private readonly NotesSession $session) {}

    public function viewData(): array
    {
        return [
            "noticeId" => $this->session->takeSavedNotice(),
            "notes" => $this->session->notes(),
        ];
    }
}
