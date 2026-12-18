<?php

declare(strict_types=1);

namespace Atom\Http;

/** @internal */
final class JsonRequestBody
{
    private ?ParameterCollection $parameters = null;
    private bool $invalid = false;

    public function __construct(private readonly string $body) {}

    public function parameters(): ParameterCollection
    {
        if ($this->parameters === null) {
            $decoded = json_decode($this->body, true);
            $this->invalid = !is_array($decoded);
            $this->parameters = new ParameterCollection($this->invalid ? [] : $decoded);
        }

        return $this->parameters;
    }

    public function isInvalid(): bool
    {
        $this->parameters();
        return $this->invalid;
    }

    public function copyFrom(self $source): void
    {
        if ($source->parameters !== null) {
            $this->parameters = clone $source->parameters;
            $this->invalid = $source->invalid;
        }
    }
}
