<?php

declare(strict_types=1);

namespace Atom\Modules\MailPreview;

use Atom\Mail\MailAddress;
use Atom\Mail\MailMessage;
use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

final class MailStore
{
    private ?PDO $connection = null;

    public function __construct(private readonly string $path, private readonly int $retentionDays = 7)
    {
        if ($retentionDays < 1) {
            throw new InvalidArgumentException("Mail retention must be at least one day.");
        }
    }

    public function record(MailMessage $message, MailAddress $sender): void
    {
        $db = $this->db();
        $db->beginTransaction();
        try {
            $db->prepare("DELETE FROM messages WHERE sent < ?")->execute([$this->cutoff()]);
            $db->prepare("INSERT INTO messages (sent, sender, recipient, cc, bcc, reply, subject, plain, html)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)")->execute([
                    time(), self::addresses([$sender]), self::addresses($message->recipients()),
                    self::addresses($message->carbonCopies()), self::addresses($message->blindCarbonCopies()),
                    self::addresses($message->replyToAddresses()), $message->subjectLine(),
                    $message->textContent(), $message->htmlContent(),
                ]);
            $id = $db->lastInsertId();
            foreach ($message->attachments() as $attachment) {
                $data = file_get_contents($attachment->path);
                if ($data === false) {
                    throw new RuntimeException("Cannot read mail attachment.");
                }
                $insert = $db->prepare("INSERT INTO attachments (message_id, name, data) VALUES (?, ?, ?)");
                $insert->bindValue(1, $id);
                $insert->bindValue(2, basename($attachment->name ?? $attachment->path));
                $insert->bindValue(3, $data, PDO::PARAM_LOB);
                $insert->execute();
            }
            $db->commit();
        } catch (Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    /** @param MailAddress[] $addresses */
    private static function addresses(array $addresses): string
    {
        return implode(", ", array_map(static fn(MailAddress $a): string =>
            $a->name === "" ? $a->address : "{$a->name} <{$a->address}>", $addresses));
    }

    /** @return list<array{id:int, sent:int, recipient:string, subject:string, unread:int}> */
    public function messages(string $search, int $offset, int $limit = 20): array
    {
        $sql = "SELECT id, sent, recipient, subject, unread FROM messages WHERE sent >= ?";
        $params = [$this->cutoff()];
        if ($search !== "") {
            $sql .= " AND instr(lower(subject || ' ' || sender || ' ' || recipient || ' ' || cc || ' ' || bcc || ' ' || reply), lower(?)) > 0";
            $params[] = $search;
        }
        $query = $this->db()->prepare($sql . " ORDER BY id DESC LIMIT ? OFFSET ?");
        $query->execute([...$params, $limit, $offset]);
        return $query->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function open(int $id): ?array
    {
        $db = $this->db();
        $query = $db->prepare("SELECT * FROM messages WHERE id = ? AND sent >= ?");
        $query->execute([$id, $this->cutoff()]);
        $message = $query->fetch();
        if (!$message) {
            return null;
        }
        if ($message["unread"]) {
            $db->prepare("UPDATE messages SET unread = 0 WHERE id = ?")->execute([$id]);
            $message["unread"] = 0;
        }
        $files = $db->prepare("SELECT id, name FROM attachments WHERE message_id = ?");
        $files->execute([$id]);
        $message["attachments"] = $files->fetchAll();
        return $message;
    }

    /** @return array{name:string, data:string}|null */
    public function attachment(int $id): ?array
    {
        $query = $this->db()->prepare("SELECT a.name, a.data FROM attachments a
            JOIN messages m ON m.id = a.message_id WHERE a.id = ? AND m.sent >= ?");
        $query->execute([$id, $this->cutoff()]);
        return $query->fetch() ?: null;
    }

    public function delete(int $id): void
    {
        $this->db()->prepare("DELETE FROM messages WHERE id = ?")->execute([$id]);
    }

    public function clear(): void
    {
        $this->db()->exec("DELETE FROM messages");
    }

    private function cutoff(): int
    {
        return time() - $this->retentionDays * 86400;
    }

    private function db(): PDO
    {
        if ($this->connection !== null) {
            return $this->connection;
        }
        $dir = dirname($this->path);
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException("Cannot create mail preview directory.");
        }
        $db = new PDO("sqlite:" . $this->path, options: [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $db->exec("PRAGMA foreign_keys = ON;
            CREATE TABLE IF NOT EXISTS messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT, sent INTEGER NOT NULL, unread INTEGER NOT NULL DEFAULT 1,
                sender TEXT NOT NULL, recipient TEXT NOT NULL, cc TEXT NOT NULL, bcc TEXT NOT NULL,
                reply TEXT NOT NULL, subject TEXT NOT NULL, plain TEXT, html TEXT
            );
            CREATE INDEX IF NOT EXISTS messages_sent ON messages(sent);
            CREATE TABLE IF NOT EXISTS attachments (
                id INTEGER PRIMARY KEY AUTOINCREMENT, message_id INTEGER NOT NULL REFERENCES messages(id) ON DELETE CASCADE,
                name TEXT NOT NULL, data BLOB NOT NULL
            );
            CREATE INDEX IF NOT EXISTS attachments_message ON attachments(message_id)");
        return $this->connection = $db;
    }
}
