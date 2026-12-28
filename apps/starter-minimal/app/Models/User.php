<?php

declare(strict_types=1);

namespace App\Models;

use Atom\Orm\Model;
use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;
use Atom\Orm\Provider\NowProvider;
use Atom\Identity\IdentityInterface;
use DateTimeImmutable;

#[Table("users")]
final class User extends Model implements IdentityInterface
{
    #[PrimaryKey("id")]
    public int $id;

    #[Column("email")]
    public string $email;

    #[Column("name")]
    public string $name = "";

    #[Column("password_hash")]
    public string $passwordHash;

    #[Column("created_at", onInsert: NowProvider::class)]
    public DateTimeImmutable $createdAt;

    #[Column("updated_at", onInsert: NowProvider::class, onUpdate: NowProvider::class)]
    public DateTimeImmutable $updatedAt;

    public function identifier(): int
    {
        return $this->id;
    }
}
