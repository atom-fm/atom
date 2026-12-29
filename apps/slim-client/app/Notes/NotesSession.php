<?php

declare(strict_types=1);

namespace App\Notes;

use RuntimeException;

final class NotesSession
{
    public function saveNote(string $note): void
    {
        $this->start();
        $_SESSION["notes"][] = $note;
        $_SESSION["savedNotice"] = "saved-note-" . count($_SESSION["notes"]);
    }

    /** @return list<string> */
    public function notes(): array
    {
        $this->start();

        return $_SESSION["notes"] ?? [];
    }

    public function takeSavedNotice(): string
    {
        $this->start();
        $notice = $_SESSION["savedNotice"] ?? "";
        unset($_SESSION["savedNotice"]);

        return $notice;
    }

    private function start(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
            throw new RuntimeException("Unable to start the notes session.");
        }
    }
}
