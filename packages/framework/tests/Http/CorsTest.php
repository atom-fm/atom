<?php

declare(strict_types=1);

namespace Atom\Tests\Http;

use Atom\Config\Config;
use Atom\Http\CorsMiddleware;
use Atom\Http\CorsOptions;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CorsTest extends TestCase
{
    public function testAllowedActualRequestReceivesCorsHeaders(): void
    {
        $middleware = new CorsMiddleware(new CorsOptions(
            allowedOrigins: "https://APP.example.com",
            exposedHeaders: "X-Request-Id",
            allowCredentials: true
        ));
        $response = $middleware->process(
            new Request("GET", "/", headers: ["Origin" => "https://app.example.com"]),
            new CorsTestHandler()
        );

        $this->assertSame("ok", $response->getContent());
        $this->assertSame("https://app.example.com", $response->headers()->get("Access-Control-Allow-Origin"));
        $this->assertSame("true", $response->headers()->get("Access-Control-Allow-Credentials"));
        $this->assertSame("X-Request-Id", $response->headers()->get("Access-Control-Expose-Headers"));
        $this->assertSame("Origin", $response->headers()->get("Vary"));
    }

    public function testDisallowedActualRequestContinuesWithoutCorsHeaders(): void
    {
        $response = (new CorsMiddleware(new CorsOptions(allowedOrigins: "https://app.example.com")))->process(
            new Request("GET", "/", headers: ["Origin" => "https://other.example.com"]),
            new CorsTestHandler()
        );

        $this->assertSame("ok", $response->getContent());
        $this->assertFalse($response->headers()->has("Access-Control-Allow-Origin"));
    }

    public function testOriginDependentResponsesVaryEvenWhenOriginIsMissingOrDenied(): void
    {
        $cors = new CorsMiddleware(new CorsOptions(allowedOrigins: "https://app.example.com", allowCredentials: true));
        foreach ([[], ["Origin" => "https://other.example.com"]] as $headers) {
            $response = $cors->process(new Request("GET", "/", headers: $headers), new CorsTestHandler("Accept"));

            self::assertSame("Accept, Origin", $response->headers()->get("Vary"));
            self::assertFalse($response->headers()->has("Access-Control-Allow-Origin"));
            self::assertFalse($response->headers()->has("Access-Control-Allow-Credentials"));
        }
    }

    public function testExistingVaryOriginOrWildcardIsPreserved(): void
    {
        $cors = new CorsMiddleware(new CorsOptions(allowedOrigins: "https://app.example.com"));
        foreach (["Accept, origin", "*"] as $vary) {
            $response = $cors->process(new Request("GET", "/"), new CorsTestHandler($vary));
            self::assertSame($vary, $response->headers()->get("Vary"));
        }
    }

    public function testOptionsWithoutOriginStillReachesTheHandler(): void
    {
        $cors = new CorsMiddleware(new CorsOptions(allowedOrigins: "https://app.example.com"));
        $handler = new CorsTestHandler();
        $response = $cors->process(new Request("OPTIONS", "/", headers: [
            "Access-Control-Request-Method" => "POST",
        ]), $handler);

        self::assertTrue($handler->called);
        self::assertSame("Origin", $response->headers()->get("Vary"));
        self::assertFalse($response->headers()->has("Access-Control-Allow-Origin"));
    }

    public function testAllowedPreflightReturnsNoContentWithoutCallingHandler(): void
    {
        $handler = new CorsTestHandler();
        $middleware = new CorsMiddleware(new CorsOptions(
            allowedOrigins: "https://app.example.com",
            allowedMethods: "GET,POST",
            allowedHeaders: "content-type,x-csrf-token",
            maxAge: 600
        ));
        $response = $middleware->process(new Request("OPTIONS", "/api", headers: [
            "Origin" => "https://app.example.com",
            "Access-Control-Request-Method" => "POST",
            "Access-Control-Request-Headers" => "Content-Type, X-CSRF-Token",
        ]), $handler);

        $this->assertSame(204, $response->getStatus());
        $this->assertFalse($handler->called);
        $this->assertSame("GET, POST", $response->headers()->get("Access-Control-Allow-Methods"));
        $this->assertSame("Content-Type, X-CSRF-Token", $response->headers()->get("Access-Control-Allow-Headers"));
        $this->assertSame("600", $response->headers()->get("Access-Control-Max-Age"));
        $this->assertSame(
            "Origin, Access-Control-Request-Method, Access-Control-Request-Headers",
            $response->headers()->get("Vary")
        );
    }

    public function testInvalidPreflightIsRejected(): void
    {
        $handler = new CorsTestHandler();
        $response = (new CorsMiddleware(new CorsOptions(
            allowedOrigins: "https://app.example.com",
            allowedMethods: "GET",
            allowedHeaders: "Content-Type"
        )))->process(new Request("OPTIONS", "/api", headers: [
            "Origin" => "https://app.example.com",
            "Access-Control-Request-Method" => "DELETE",
        ]), $handler);

        $this->assertSame(403, $response->getStatus());
        $this->assertFalse($handler->called);
        $this->assertFalse($response->headers()->has("Access-Control-Allow-Origin"));
    }

    public function testPreflightMethodOnlyAllowsSpacesAndTabsAroundTheToken(): void
    {
        $middleware = new CorsMiddleware(new CorsOptions(allowedOrigins: "*", allowedMethods: "GET"));
        foreach ([" \tGET " => 204, "GET\r\n" => 403, "\0GET" => 403] as $method => $expected) {
            $response = $middleware->process(new Request("OPTIONS", "/api", headers: [
                "Origin" => "https://app.example.com",
                "Access-Control-Request-Method" => $method,
            ]), new CorsTestHandler());

            self::assertSame($expected, $response->getStatus());
        }
    }

    public function testWildcardOriginWorksWithoutCredentials(): void
    {
        $response = (new CorsMiddleware(new CorsOptions(allowedOrigins: "*")))->process(
            new Request("GET", "/", headers: ["Origin" => "https://any.example"]),
            new CorsTestHandler()
        );

        $this->assertSame("*", $response->headers()->get("Access-Control-Allow-Origin"));
        $this->assertFalse($response->headers()->has("Vary"));
    }

    public function testWildcardAllowedHeadersStillRejectsMalformedRequestedHeader(): void
    {
        $response = (new CorsMiddleware(new CorsOptions(
            allowedOrigins: "https://app.example.com",
            allowedHeaders: "*"
        )))->process(new Request("OPTIONS", "/api", headers: [
            "Origin" => "https://app.example.com",
            "Access-Control-Request-Method" => "GET",
            "Access-Control-Request-Headers" => "X-Good\r\nInjected",
        ]), new CorsTestHandler());

        $this->assertSame(403, $response->getStatus());
        $this->assertFalse($response->headers()->has("Access-Control-Allow-Headers"));
    }

    public function testWildcardOriginWithCredentialsIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new CorsMiddleware(new CorsOptions(allowedOrigins: "*", allowCredentials: true));
    }

    public function testOptionsHydrateFromEnvironmentConfiguration(): void
    {
        $options = Config::fromEnv([
            "CORS_ALLOWED_ORIGINS" => "https://app.example.com",
            "CORS_ALLOW_CREDENTIALS" => "true",
            "CORS_MAX_AGE" => "300",
        ])->options(CorsOptions::class);

        $this->assertSame("https://app.example.com", $options->allowedOrigins);
        $this->assertTrue($options->allowCredentials);
        $this->assertSame(300, $options->maxAge);
    }
}

final class CorsTestHandler implements RequestHandlerInterface
{
    public bool $called = false;

    public function __construct(private ?string $vary = null) {}

    public function handle(Request $request): Response
    {
        $this->called = true;
        return (new Response())->header("Vary", $this->vary)->content("ok");
    }
}
