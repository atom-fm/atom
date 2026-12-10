<?php

declare(strict_types=1);

namespace Atom\Page;

interface StateSerializerInterface
{
    public function serialize(object $model): string;

    public function deserialize(object $model, ?string $state): void;
}
