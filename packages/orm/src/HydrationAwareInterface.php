<?php

declare(strict_types=1);

namespace Atom\Orm;

interface HydrationAwareInterface
{
    public function afterHydration(EntityMetadata $metadata): void;
}
