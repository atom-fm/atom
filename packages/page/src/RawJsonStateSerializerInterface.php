<?php

declare(strict_types=1);

namespace Atom\Page;

/** JSON without the Base64URL wrapper for transports that encode their own payload. */
interface RawJsonStateSerializerInterface extends StateSerializerInterface
{
    public function serializeJson(object $model): string;

    public function deserializeJson(object $model, string $json): void;
}
