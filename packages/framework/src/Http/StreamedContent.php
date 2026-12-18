<?php

declare(strict_types=1);

namespace Atom\Http;

final readonly class StreamedContent implements ResponseBodyInterface
{
    /**
     * @param callable(StreamWriter): void $stream
     */
    public function __construct(private mixed $stream)
    {
        if (!is_callable($stream)) {
            throw new \InvalidArgumentException("Streamed content must be callable.");
        }
    }

    public function emit(): void
    {
        ($this->stream)(new StreamWriter());
    }

    public function getContents(): string
    {
        return "";
    }
}
