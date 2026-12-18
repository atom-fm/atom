<?php

declare(strict_types=1);

namespace App\Models;

use Atom\Orm\Model;
use Atom\Orm\Attributes\Column;
use Atom\Orm\Attributes\PrimaryKey;
use Atom\Orm\Attributes\Table;

#[Table("categories")]
final class Category extends Model
{
    #[PrimaryKey("id")]
    public int $id;

    #[Column("name")]
    public string $name;

    #[Column("slug")]
    public string $slug;
}
