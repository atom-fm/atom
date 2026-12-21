<?php

declare(strict_types=1);

namespace Atom\Hydrator;

use Atom\Http\Request;

final readonly class HydrationContext
{
    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @param array<string, mixed> $route
     */
    public function __construct(
        public array $body = [],
        public array $query = [],
        public array $route = [],
        public ?Request $request = null
    ) {
    }

    /**
     * @param array<string, mixed> $route
     */
    public static function fromRequest(Request $request, array $route = []): self
    {
        return new self(
            $request->post()->toArray(),
            $request->query()->toArray(),
            $route,
            $request
        );
    }

    public function handlerSource(HydrationTarget $target, bool $includeBody = false): ?string
    {
        if ($target->source !== null) {
            return $target->source;
        }
        if ($target->typeName !== null && !$target->isBuiltin) {
            return null;
        }

        return match (true) {
            array_key_exists($target->name, $this->route) => "route",
            // Page actions fall back to the body, then the query, even for missing required inputs.
            $includeBody => "auto",
            array_key_exists($target->name, $this->query) => "query",
            default => null,
        };
    }

    public function get(string $source, string $name): mixed
    {
        return $this->resolve($source, $name)["value"];
    }

    /** @return array{found: bool, value: mixed} */
    public function resolve(string $source, string $name): array
    {
        return match ($this->sourceFor($source, $name)) {
            "body" => $this->arrayValue($this->body, $name),
            "query" => $this->arrayValue($this->query, $name),
            "route" => $this->arrayValue($this->route, $name),
            "header" => $this->request !== null && $this->request->headers()->has($name)
                ? ["found" => true, "value" => $this->request->headers()->get($name)]
                : ["found" => false, "value" => null],
            "file" => $this->request !== null && $this->request->files()->has($name)
                ? ["found" => true, "value" => $this->request->files()->get($name)]
                : ["found" => false, "value" => null],
        };
    }

    /** @return "body"|"query"|"route"|"header"|"file" */
    public function sourceFor(string $source, string $name): string
    {
        return match ($source) {
            "body", "query", "route", "header", "file" => $source,
            "uri" => array_key_exists($name, $this->route) ? "route" : "query",
            default => $this->automaticSource($name),
        };
    }

    /** @param array<string, mixed> $values @return array{found: bool, value: mixed} */
    private function arrayValue(array $values, string $name): array
    {
        return array_key_exists($name, $values)
            ? ["found" => true, "value" => $values[$name]]
            : ["found" => false, "value" => null];
    }

    /** @return "body"|"query"|"route" */
    private function automaticSource(string $name): string
    {
        return match (true) {
            array_key_exists($name, $this->body) => "body",
            array_key_exists($name, $this->query) => "query",
            array_key_exists($name, $this->route) => "route",
            default => "body",
        };
    }
}
