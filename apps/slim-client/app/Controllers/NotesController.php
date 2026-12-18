<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Notes\NotesSession;
use App\View\View;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class NotesController
{
    public function __construct(private View $view, private NotesSession $session)
    {
    }

    public function index(): ResponseInterface
    {
        return $this->form();
    }

    public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $fields = (array) $request->getParsedBody();
        if (!$this->session->acceptsToken($fields["_csrf"] ?? null)) {
            return $this->form(error: "Your session expired. Please try again.", status: 403);
        }

        $note = is_string($fields["note"] ?? null) ? $fields["note"] : "";
        if (preg_match("/.{3}/su", trim($note)) !== 1) {
            return $this->form($note, "Enter at least 3 characters.", status: 422);
        }

        $this->session->saveNote(trim($note));

        return $response->withHeader("Location", "/archive")->withStatus(303);
    }

    public function archive(): ResponseInterface
    {
        return $this->view->render("Archive", [
            "noticeId" => $this->session->takeSavedNotice(),
            "notes" => $this->session->notes(),
        ]);
    }

    private function form(string $note = "", string $error = "", int $status = 200): ResponseInterface
    {
        return $this->view->render("FieldNotes", [
            "csrfToken" => $this->session->csrfToken(),
            "note" => $note,
            "error" => $error,
        ], status: $status);
    }
}
