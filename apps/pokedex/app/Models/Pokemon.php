<?php

declare(strict_types=1);

namespace App\Models;

use Atom\Orm\Model;
use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;

#[Table("pokemon")]
final class Pokemon extends Model
{
    #[PrimaryKey(autoIncrement: false)]
    public int $id;

    #[Column]
    public string $name;

    #[Column("primary_type")]
    public string $primaryType;
}
