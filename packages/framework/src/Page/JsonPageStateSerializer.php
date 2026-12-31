<?php

declare(strict_types=1);

namespace Atom\Page;

final readonly class JsonPageStateSerializer implements PageStateSerializerInterface
{
    public function __construct(private StateSerializerInterface $serializer = new JsonStateSerializer()) {}

    public function serialize(Page $page): string
    {
        return $this->serializer->serialize($page);
    }

    public function serializeForEncryption(Page $page): string
    {
        if ($this->serializer instanceof RawJsonStateSerializerInterface) {
            return $this->serializer->serializeJson($page);
        }
        return $this->serialize($page);
    }

    public function deserialize(Page $page, ?string $state): void
    {
        // Older encrypted snapshots and internal navigation use Base64URL.
        if ($state !== null && str_starts_with($state, "{") && $this->serializer instanceof RawJsonStateSerializerInterface) {
            $this->serializer->deserializeJson($page, $state);
            return;
        }
        $this->serializer->deserialize($page, $state);
    }
}
