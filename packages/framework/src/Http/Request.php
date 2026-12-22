<?php

declare(strict_types=1);

namespace Atom\Http;

final readonly class Request
{
    private ParameterCollection $query;
    private ParameterCollection|JsonRequestBody $post;
    private FileCollection $files;
    private ParameterCollection $server;
    private RequestHeaders $requestHeaders;

    /**
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $parsedBody
     * @param array<string, mixed> $serverParams
     * @param array<string, mixed> $files
     * @param array<string, string|string[]|int|float|bool|null> $headers
     */
    public function __construct(
        private string $method,
        private string $path,
        array $queryParams = [],
        array $parsedBody = [],
        private string $body = "",
        array $serverParams = [],
        array $files = [],
        array $headers = []
    ) {
        $this->query = new ParameterCollection($queryParams);
        $this->server = new ParameterCollection($serverParams);
        $this->files = new FileCollection($files);
        $this->requestHeaders = new RequestHeaders($serverParams, $headers);

        $this->post = $body !== "" && $this->hasJsonContentType()
            ? new JsonRequestBody($body)
            : new ParameterCollection($parsedBody);
    }

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?: "/";
        $body = file_get_contents("php://input");

        return new self(
            $_SERVER["REQUEST_METHOD"] ?? "GET",
            $path,
            $_GET,
            $_POST,
            $body === false ? "" : $body,
            $_SERVER,
            $_FILES
        );
    }

    public function hasInvalidJsonBody(): bool
    {
        return $this->post instanceof JsonRequestBody && $this->post->isInvalid();
    }

    public function hasJsonContentType(): bool
    {
        $contentType = $this->headers()->get("Content-Type", "") ?? "";
        $mediaType = strtolower(trim(explode(";", $contentType, 2)[0]));

        return $mediaType === "application/json" || str_ends_with($mediaType, "+json");
    }

    public function acceptsJson(): bool
    {
        $accept = strtolower($this->headers()->get("Accept", "") ?? "");
        return str_contains($accept, "application/json") || str_contains($accept, "+json");
    }

    public function getMethod(): string
    {
        return strtoupper($this->method);
    }

    public function withMethod(string $method): self
    {
        return $this->copy($method, $this->getServerParams(), $this->headers());
    }

    /**
     * Server parameters replace server-backed headers. An explicit header list replaces all headers.
     *
     * @param array<string, mixed> $serverParams
     * @param array<string, string|string[]|int|float|bool|null>|null $headers
     */
    public function withServerParams(array $serverParams, ?array $headers = null): self
    {
        if ($headers === null) {
            $updated = $this->headers()->withServerHeaders($this->getServerParams(), $serverParams);
        } else {
            $updated = new HeaderCollection($headers);
            $serverParams = $updated->replaceServerHeaders($serverParams);
        }

        return $this->copy($serverParams["REQUEST_METHOD"] ?? $this->method, $serverParams, $updated);
    }

    public function withHeader(string $name, string $value): self
    {
        $headers = clone $this->headers();
        $headers->set($name, $value);
        $server = $headers->updateServerHeader($this->getServerParams(), $name);

        return $this->copy($this->method, $server, $headers);
    }

    /** @param array<string, mixed> $server */
    private function copy(string $method, array $server, HeaderCollection $headers): self
    {
        $server["REQUEST_METHOD"] = strtoupper($method);

        $copy = new self(
            $server["REQUEST_METHOD"],
            $this->path,
            $this->getQueryParams(),
            $this->post instanceof ParameterCollection ? $this->post->toArray() : [],
            $this->body,
            $server,
            $this->files->toArray(),
            $headers->toArray()
        );
        if ($this->post instanceof JsonRequestBody && $copy->post instanceof JsonRequestBody) {
            $copy->post->copyFrom($this->post);
        }

        return $copy;
    }

    public function getPath(): string
    {
        return $this->path === "" ? "/" : $this->path;
    }

    /** The application directory as encoded in the request, without a trailing slash. */
    public function getBasePath(): string
    {
        $script = str_replace("\\", "/", $this->server()->string("SCRIPT_NAME"));
        $base = rtrim(dirname($script), "/");
        if ($base === "" || $base === ".") {
            return "";
        }

        $path = explode("?", $this->getPath(), 2)[0];
        if ($path === $base || str_starts_with($path, $base . "/")) {
            return $base;
        }

        // SCRIPT_NAME can be decoded. Match segments without decoding the route.
        if (str_contains($path, "%")) {
            $directory = explode("/", $base);
            $prefix = array_slice(explode("/", $path, count($directory) + 1), 0, count($directory));
            if (array_map(rawurldecode(...), $prefix) === $directory) {
                return implode("/", $prefix);
            }
        }
        return "";
    }

    public function getRequestUri(): string
    {
        return self::buildUri($this->getPath(), $this->getQueryParams());
    }

    /** @param array<array-key, mixed> $query */
    public static function buildUri(string $path, array $query): string
    {
        $encoded = http_build_query($query, "", "&", PHP_QUERY_RFC3986);

        return ($path === "" ? "/" : $path) . ($encoded === "" ? "" : "?" . $encoded);
    }

    public function isSecure(): bool
    {
        return $this->getScheme() === "https";
    }

    public function getScheme(): string
    {
        return in_array(strtolower($this->server->string("HTTPS")), ["1", "on", "true"], true)
            || $this->server->int("SERVER_PORT") === 443
            ? "https"
            : "http";
    }

    public function getHost(): string
    {
        $host = $this->server->get("HTTP_HOST");
        return is_scalar($host) ? (string) $host : ($this->headers()->get("Host") ?? "");
    }

    public function getClientIp(): string
    {
        return $this->server->string("REMOTE_ADDR");
    }

    public function query(): ParameterCollection
    {
        return $this->query;
    }

    public function post(): ParameterCollection
    {
        return $this->post instanceof JsonRequestBody ? $this->post->parameters() : $this->post;
    }

    public function files(): FileCollection
    {
        return $this->files;
    }

    public function server(): ParameterCollection
    {
        return $this->server;
    }

    public function headers(): HeaderCollection
    {
        return $this->requestHeaders->headers();
    }

    public function cookies(): CookieCollection
    {
        return $this->requestHeaders->cookies();
    }

    /**
     * @return array<string, mixed>
     */
    public function getQueryParams(): array
    {
        return $this->query->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function getParsedBody(): array
    {
        return $this->post()->toArray();
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * @return array<string, mixed>
     */
    public function getServerParams(): array
    {
        return $this->server->toArray();
    }
}
