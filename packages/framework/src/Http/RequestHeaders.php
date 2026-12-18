<?php

declare(strict_types=1);

namespace Atom\Http;

/** @internal */
final class RequestHeaders
{
    private ?HeaderCollection $headers = null;
    private ?CookieCollection $cookies = null;
    private string $cookieHeader = "";

    /**
     * @param array<string, mixed> $server
     * @param array<string, string|string[]|int|float|bool|null> $explicit
     */
    public function __construct(private array $server, private array $explicit) {}

    public function headers(): HeaderCollection
    {
        if ($this->headers === null) {
            $this->headers = $this->explicit === []
                ? HeaderCollection::fromServer($this->server)
                : new HeaderCollection($this->explicit);
            // Capture the original value before callers can mutate the headers.
            $this->cookieHeader = $this->headers->get("Cookie") ?? "";
            $this->server = $this->explicit = [];
        }

        return $this->headers;
    }

    public function cookies(): CookieCollection
    {
        if ($this->cookies === null) {
            $this->headers();
            $this->cookies = CookieCollection::fromHeader($this->cookieHeader);
        }

        return $this->cookies;
    }
}
