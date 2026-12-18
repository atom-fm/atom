<?php

declare(strict_types=1);

namespace Atom\Http;

use Stringable;

final readonly class StreamWriter
{
    public function write(string|Stringable $content): self
    {
        echo $content;
        return $this;
    }

    public function line(string|Stringable $content = ""): self
    {
        return $this->write($content)->write(PHP_EOL);
    }

    public function __invoke(string $content): void
    {
        $this->write($content);
    }
}
