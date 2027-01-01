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
        return PageStateManager::serialize($page, $this->serializer, true);
    }

    public function deserialize(Page $page, ?string $state): void
    {
        PageStateManager::deserialize($page, $this->serializer, $state);
    }
}
