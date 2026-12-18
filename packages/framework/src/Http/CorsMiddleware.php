<?php

declare(strict_types=1);

namespace Atom\Http;

use InvalidArgumentException;

final readonly class CorsMiddleware implements MiddlewareInterface
{
    /** @var string[] */
    private array $origins;
    /** @var string[] */
    private array $methods;
    /** @var string[] */
    private array $headers;
    /** @var string[] */
    private array $exposedHeaders;

    public function __construct(private CorsOptions $options)
    {
        $this->origins = $this->list(strtolower($options->allowedOrigins));
        $this->methods = array_map("strtoupper", $this->list($options->allowedMethods));
        $this->headers = $this->list(strtolower($options->allowedHeaders));
        $this->exposedHeaders = $this->list($options->exposedHeaders);

        foreach ($this->methods as $method) {
            if (!$this->isToken($method)) {
                throw new InvalidArgumentException("CORS allowed methods must contain valid HTTP tokens.");
            }
        }
        foreach ([...$this->headers, ...$this->exposedHeaders] as $header) {
            if (!$this->isToken($header)) {
                throw new InvalidArgumentException("CORS header names must contain valid HTTP tokens.");
            }
        }

        if ($options->allowCredentials && in_array("*", $this->origins, true)) {
            throw new InvalidArgumentException("CORS wildcard origins cannot be combined with credentials.");
        }
        if ($options->maxAge < 0) {
            throw new InvalidArgumentException("CORS max age cannot be negative.");
        }
    }

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $origin = trim($request->headers()->get("Origin") ?? "");
        $allowedOrigin = $origin === "" ? null : $this->allowedOrigin($origin);
        if ($origin !== "" && $this->isPreflight($request)) {
            return $this->preflight($request, $allowedOrigin);
        }

        $response = $handler->handle($request);
        $this->applyOrigin($response, $allowedOrigin);
        if ($allowedOrigin !== null && $this->exposedHeaders !== []) {
            $this->setIfMissing($response, "Access-Control-Expose-Headers", implode(", ", $this->exposedHeaders));
        }

        return $response;
    }

    private function preflight(Request $request, ?string $allowedOrigin): Response
    {
        $method = strtoupper(trim($request->headers()->get("Access-Control-Request-Method") ?? "", " \t"));
        $requestedHeaders = $this->list(
            $request->headers()->get("Access-Control-Request-Headers") ?? ""
        );

        if ($allowedOrigin === null || !in_array($method, $this->methods, true)
            || !$this->headersAllowed($requestedHeaders)) {
            return (new Response())->status(HttpStatus::Forbidden)->content("CORS preflight request denied.");
        }

        $response = (new Response())->status(HttpStatus::NoContent);
        $this->applyOrigin($response, $allowedOrigin);
        $response->header("Access-Control-Allow-Methods", implode(", ", $this->methods));
        if ($requestedHeaders !== []) {
            $response->header("Access-Control-Allow-Headers", implode(", ", $requestedHeaders));
        }
        if ($this->options->maxAge > 0) {
            $response->header("Access-Control-Max-Age", (string) $this->options->maxAge);
        }
        $this->vary($response, "Access-Control-Request-Method");
        $this->vary($response, "Access-Control-Request-Headers");

        return $response;
    }

    private function applyOrigin(Response $response, ?string $origin): void
    {
        // A cached response without CORS headers must not replace an allowed origin's response.
        if ($this->origins !== [] && $origin !== "*") {
            $this->vary($response, "Origin");
        }
        if ($origin === null) {
            return;
        }

        $this->setIfMissing($response, "Access-Control-Allow-Origin", $origin);
        if ($this->options->allowCredentials) {
            $this->setIfMissing($response, "Access-Control-Allow-Credentials", "true");
        }
    }

    private function allowedOrigin(string $origin): ?string
    {
        if (in_array("*", $this->origins, true)) {
            return "*";
        }
        return in_array(strtolower($origin), $this->origins, true) ? $origin : null;
    }

    private function isPreflight(Request $request): bool
    {
        return $request->getMethod() === "OPTIONS"
            && $request->headers()->has("Access-Control-Request-Method");
    }

    /** @param string[] $requested */
    private function headersAllowed(array $requested): bool
    {
        $wildcard = in_array("*", $this->headers, true);
        foreach ($requested as $header) {
            if (!$this->isToken($header) || (!$wildcard && !in_array(strtolower($header), $this->headers, true))) {
                return false;
            }
        }
        return true;
    }

    private function isToken(string $value): bool
    {
        return $value !== "" && preg_match("/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/D", $value) === 1;
    }

    /** @return string[] */
    private function list(string $value): array
    {
        return array_values(array_filter(array_map("trim", explode(",", $value)), static fn(string $item): bool => $item !== ""));
    }

    private function setIfMissing(Response $response, string $name, string $value): void
    {
        if (!$response->headers()->has($name)) {
            $response->header($name, $value);
        }
    }

    private function vary(Response $response, string $name): void
    {
        $values = $this->list($response->headers()->get("Vary") ?? "");
        foreach ($values as $value) {
            if ($value === "*" || strcasecmp($value, $name) === 0) {
                return;
            }
        }
        $values[] = $name;
        $response->header("Vary", implode(", ", $values));
    }
}
