<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Notes\NotesSession;
use App\Pages\ArchivePage;
use App\Pages\FieldNotesPage;
use Atom\Slim\PageResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final readonly class NotesController
{
    public function __construct(private PageResponder $pages, private NotesSession $session) {}

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->pages->respond($request, $response, new FieldNotesPage($this->session, $request, $response));
    }

    public function archive(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->pages->respond($request, $response, new ArchivePage($this->session));
    }
}
