<?php

declare(strict_types=1);

namespace Atom\Orm\Relation;

use Atom\Orm\Db;

final class HasManyRelation extends Relation
{
    public function load(Db $db, array $models): void
    {
        $this->loadByKeys($db, $models, $this->relation->localKey, $this->relation->foreignKey, many: true);
    }
}
