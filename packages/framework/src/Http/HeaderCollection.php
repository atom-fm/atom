<?php

declare(strict_types=1);

namespace Atom\Http;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * @implements IteratorAggregate<string, string[]>
 */
final class HeaderCollection implements Countable, IteratorAggregate, JsonSerializable
{
    /** @var array<string, array{name: string, values: string[]}> */
    private array $headers = [];

    /**
     * @param array<string, string|string[]|int|float|bool|null> $headers
     */
    public function __construct(array $headers = [])
    {
        foreach ($headers as $name => $value) {
            if (is_array($value)) {
                foreach ($value as $item) {
                    $this->add($name, $item);
                }
            } else {
                $this->set($name, $value);
            }
        }
    }

    /**
     * @param array<string, string|string[]|int|float|bool|null> $headers
     */
    public static function from(array $headers): self
    {
        return new self($headers);
    }

    /** @param array<string, mixed> $server */
    public static function fromServer(array $server): self
    {
        $headers = new self();
        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_scalar($value) || !self::isServerHeader($key)) {
                continue;
            }

            $field = str_starts_with($key, "HTTP_") ? substr($key, 5) : $key;
            if ($field !== $key && self::isContentKey($field) && isset($server[$field])) {
                continue;
            }

            $name = ucwords(str_replace("_", "-", strtolower($field)), "-");
            $headers->set($name, (string) $value);
        }

        return $headers;
    }

    private static function isContentKey(string $key): bool
    {
        return $key === "CONTENT_TYPE" || $key === "CONTENT_LENGTH";
    }

    private static function isServerHeader(string $key): bool
    {
        return str_starts_with($key, "HTTP_") || self::isContentKey($key);
    }

    public static function serverKey(string $name): string
    {
        $key = strtoupper(str_replace("-", "_", $name));
        return self::isContentKey($key) ? $key : "HTTP_" . $key;
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, mixed>
     */
    public function replaceServerHeaders(array $server): array
    {
        foreach ($server as $key => $_) {
            if (is_string($key) && self::isServerHeader($key)) {
                unset($server[$key]);
            }
        }
        foreach ($this->headers as $header) {
            $server[self::serverKey($header["name"])] = implode(", ", $header["values"]);
        }

        return $server;
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, mixed>
     */
    public function updateServerHeader(array $server, string $name): array
    {
        $key = self::serverKey($name);
        if (self::isContentKey($key)) {
            unset($server["HTTP_" . $key]);
        }
        $value = $this->get($name);
        if ($value === null) {
            unset($server[$key]);
        } else {
            $server[$key] = $value;
        }

        return $server;
    }

    /**
     * @param array<string, mixed> $previous
     * @param array<string, mixed> $server
     */
    public function withServerHeaders(array $previous, array $server): self
    {
        $updated = clone $this;
        $incoming = self::fromServer($server);
        foreach ($this->headers as $name => $header) {
            $key = self::serverKey($header["name"]);
            $wasServerHeader = isset($previous[$key])
                || (self::isContentKey($key) && isset($previous["HTTP_" . $key]));
            if ($wasServerHeader && !isset($incoming->headers[$name])) {
                unset($updated->headers[$name]);
            }
        }
        foreach ($incoming->headers as $name => $header) {
            // Keep the original casing and separate values when the joined value is unchanged.
            if ($this->get($header["name"]) !== $header["values"][0]) {
                $updated->headers[$name] = $header;
            }
        }

        return $updated;
    }

    public function has(string $name): bool
    {
        return isset($this->headers[$this->normalize($name)]);
    }

    public function get(string $name, ?string $default = null): ?string
    {
        $values = $this->all($name);
        return $values === [] ? $default : implode(", ", $values);
    }

    /**
     * @return ($name is null ? array<string, string[]> : string[])
     */
    public function all(?string $name = null): array
    {
        if ($name === null) {
            return $this->toArray();
        }

        return $this->headers[$this->normalize($name)]["values"] ?? [];
    }

    public function set(string $name, string|int|float|bool|null $value): self
    {
        if ($value === null || $value === "") {
            return $this->remove($name);
        }

        $this->headers[$this->normalize($name)] = [
            "name" => $name,
            "values" => [(string) $value],
        ];

        return $this;
    }

    public function add(string $name, string|int|float|bool $value): self
    {
        $key = $this->normalize($name);
        $this->headers[$key] ??= ["name" => $name, "values" => []];
        $this->headers[$key]["values"][] = (string) $value;
        return $this;
    }

    public function remove(string $name): self
    {
        unset($this->headers[$this->normalize($name)]);
        return $this;
    }

    /**
     * @return array<string, string[]>
     */
    public function toArray(): array
    {
        $headers = [];
        foreach ($this->headers as $header) {
            $headers[$header["name"]] = $header["values"];
        }
        return $headers;
    }

    public function count(): int
    {
        return count($this->headers);
    }

    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->toArray());
    }

    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    private function normalize(string $name): string
    {
        return strtolower($name);
    }
}
