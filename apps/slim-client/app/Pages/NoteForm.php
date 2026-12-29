<?php

declare(strict_types=1);

namespace App\Pages;

use App\Notes\NotesSession;
use Atom\Page\PageAction;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class NoteForm
{
    public string $note = "";
    public string $error = "";
    public int $status = 200;

    public function __construct(
        private readonly NotesSession $session,
        private readonly ServerRequestInterface $request,
        private readonly ResponseInterface $response,
    ) {}

    #[PageAction]
    public function submit(bool $commit): ?ResponseInterface
    {
        $fields = (array) $this->request->getParsedBody();
        $this->note = is_string($fields["note"] ?? null) ? $fields["note"] : "";
        if (preg_match("/.{3}/su", trim($this->note)) !== 1) {
            $this->error = "Enter at least 3 characters.";
            $this->status = 422;
            return null;
        }

        if (!$commit) {
            return null;
        }

        $this->session->saveNote(trim($this->note));
        return $this->response->withHeader("Location", "/archive")->withStatus(303);
    }
}
