<?php

declare(strict_types=1);

namespace App\Models;

use Atom\Orm\Model;
use Atom\Orm\Attributes\BelongsTo;
use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;

#[Table("team_members")]
final class TeamMember extends Model
{
    #[PrimaryKey]
    public int $id;

    #[Column("pokemon_id")]
    public int $pokemonId;

    #[BelongsTo(Pokemon::class, "pokemon_id")]
    public ?Pokemon $pokemon = null;
}
