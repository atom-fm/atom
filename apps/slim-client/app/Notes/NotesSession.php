<?php

declare(strict_types=1);

namespace App\Notes;

use RuntimeException;

final class NotesSession
{
    public function csrfToken(): string
    {
        $this->start();

        return $_SESSION["token"] ??= bin2hex(random_bytes(32));
    }

    public function acceptsToken(mixed $token): bool
    {
        $this->start();

        return isset($_SESSION["token"]) && is_string($token) && hash_equals($_SESSION["token"], $token);
    }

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
