<?php

declare(strict_types=1);

namespace Atom\View\Parser;

use Atom\View\TemplateLocation;

/** @internal Only used while parsing a file. Cached nodes retain just their location. */
final class TemplateSource
{
    private int $offset = 0;
    private int $line = 1;

    public function __construct(private readonly string $path, private readonly string $source) {}

    public function at(int $offset): TemplateLocation
    {
        if ($offset < $this->offset) {
            $this->offset = 0;
            $this->line = 1;
        }
        $this->line += substr_count($this->source, "\n", $this->offset, $offset - $this->offset);
        $this->offset = $offset;
        return new TemplateLocation($this->path, $this->line);
    }

    public function expression(int $offset): TemplateLocation
    {
        return $this->at($offset + strspn($this->source, " \t\r\n", $offset));
    }
}
