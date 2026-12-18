<?php

declare(strict_types=1);

namespace Atom\Orm\Relation;

use Atom\Orm\Db;

final class BelongsToRelation extends Relation
{
    public function load(Db $db, array $models): void
    {
        $this->loadByKeys($db, $models, $this->relation->foreignKey, $this->relation->ownerKey);
    }
}
