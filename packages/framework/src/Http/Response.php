<?php

declare(strict_types=1);

namespace Atom\Http;

class Response
{
    private int $status = HttpStatus::Ok->value;
    private HeaderCollection $headers;
    private ResponseBodyInterface $body;

    public function __construct(private ?CookieJar $cookieJar = null)
    {
        $this->headers = new HeaderCollection();
        $this->body = new ContentStream();
    }

    public function cookie(Cookie $cookie): self
    {
        if ($this->cookieJar !== null) {
            $this->cookieJar->set($cookie);
        } else {
            $this->addHeader("Set-Cookie", $cookie->toHeader());
        }

        return $this;
    }

    public function removeCookie(string $name, string $path = "/", string $domain = ""): self
    {
        return $this->cookie(Cookie::forget($name, $path, $domain));
    }

    public function status(HttpStatus|int $status): self
    {
        $this->status = $status instanceof HttpStatus ? $status->value : $status;
        return $this;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getReasonPhrase(): string
    {
        return HttpStatus::tryFrom($this->status)?->reasonPhrase() ?? "";
    }

    public function redirect(string $location, HttpStatus|int $status = HttpStatus::Found): self
    {
        return $this->header("Location", $location)->status($status);
    }

    /** @throws \JsonException */
    public function json(mixed $data): self
    {
        $content = json_encode($data, JSON_THROW_ON_ERROR);

        return $this->header("Content-Type", "application/json")->content($content);
    }

    public function created(string $location, mixed $data): self
    {
        return $this->json($data)->status(HttpStatus::Created)->header("Location", $location);
    }

    public function noContent(): self
    {
        return $this->status(HttpStatus::NoContent)
            ->header("Content-Type", null)
            ->header("Content-Length", null)
            ->header("Transfer-Encoding", null)
            ->content("");
    }

    public function error(HttpStatus $status, string $message): self
    {
        return $this->json(["error" => $message])->status($status);
    }

    public function notFound(string $message): self
    {
        return $this->error(HttpStatus::NotFound, $message);
    }

    public function conflict(string $message): self
    {
        return $this->error(HttpStatus::Conflict, $message);
    }

    public function unprocessableContent(string $message): self
    {
        return $this->error(HttpStatus::UnprocessableContent, $message);
    }

    public function header(string $name, string|int|float|bool|null $value): self
    {
        $this->headers->set($name, $value);
        return $this;
    }

    public function addHeader(string $name, string|int|float|bool $value): self
    {
        $this->headers->add($name, $value);
        return $this;
    }

    /**
     * @param array<string, string|int|float|bool|null> $headers
     */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->header($name, $value);
        }
        return $this;
    }

    /**
     * @return array<string, string[]>
     */
    public function getHeaders(): array
    {
        return $this->headers->toArray();
    }

    public function headers(): HeaderCollection
    {
        return $this->headers;
    }

    public function write(string $content): self
    {
        if (!$this->body instanceof ContentStream) {
            return $this->content($content);
        }

        $this->body->write($content);
        return $this;
    }

    public function content(string $content): self
    {
        $this->body = new ContentStream($content);
        return $this;
    }

    public function getContent(): string
    {
        return $this->body->getContents();
    }

    public function body(): ResponseBodyInterface
    {
        return $this->body;
    }

    /**
     * @param callable(StreamWriter): void $stream
     */
    public function stream(callable $stream): self
    {
        $this->body = new StreamedContent($stream);
        return $this;
    }

    public function getBody(): ResponseBodyInterface
    {
        return $this->body();
    }

    public function sendContent(): void
    {
        $this->body->emit();
    }
}
