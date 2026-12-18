<?php

declare(strict_types=1);

namespace Atom\Tests\Http;

use Atom\Http\HeaderCollection;
use Atom\Http\ContentStream;
use Atom\Http\CookieCollection;
use Atom\Http\Cookie;
use Atom\Http\CookieJar;
use Atom\Http\ParameterCollection;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Http\StreamedContent;
use Atom\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

final class HttpCollectionTest extends TestCase
{
    public function testBooleanDefaultsDistinguishMissingValuesFromExplicitFalse(): void
    {
        $parameters = new ParameterCollection([
            "unset" => null,
            "invalid" => "unknown",
            "disabled" => "off",
            "zero" => "0",
            "flag" => false,
        ]);

        self::assertTrue($parameters->bool("missing", true));
        self::assertTrue($parameters->bool("unset", true));
        self::assertTrue($parameters->bool("invalid", true));
        self::assertFalse($parameters->bool("disabled", true));
        self::assertFalse($parameters->bool("zero", true));
        self::assertFalse($parameters->bool("flag", true));
        self::assertFalse($parameters->bool("missing"));
    }

    public function testParametersCanBeReadAsTypedValues(): void
    {
        $parameters = new ParameterCollection([
            "name" => "Atom",
            "page" => "2",
            "enabled" => "true",
            "tags" => ["php"],
        ]);

        $this->assertSame("Atom", $parameters->string("name"));
        $this->assertSame(2, $parameters->int("page"));
        $this->assertTrue($parameters->bool("enabled"));
        $this->assertSame("fallback", $parameters->string("tags", "fallback"));
        $this->assertSame(["name" => "Atom"], $parameters->only(["name"]));
        $this->assertSame(["page" => "2", "enabled" => "true", "tags" => ["php"]], $parameters->except(["name"]));
    }

    public function testHeadersAreCaseInsensitiveAndKeepMultipleValues(): void
    {
        $headers = new HeaderCollection(["Content-Type" => "text/plain"]);

        $headers->add("content-type", "charset=utf-8");
        $headers->set("X-Request-Id", "abc");

        $this->assertTrue($headers->has("CONTENT-TYPE"));
        $this->assertSame("text/plain, charset=utf-8", $headers->get("Content-Type"));
        $this->assertSame(["text/plain", "charset=utf-8"], $headers->all("content-type"));
        $this->assertSame([
            "Content-Type" => ["text/plain", "charset=utf-8"],
            "X-Request-Id" => ["abc"],
        ], $headers->toArray());
    }

    public function testCookiesAreParsedWithoutPhpNameOrValueMangling(): void
    {
        $cookies = CookieCollection::fromHeader(
            'theme=dark; preferences.theme=compact; token=a+b%2Bc; quoted="hello%20world"; payload=a=b; theme=light; invalid'
        );

        $this->assertSame("dark", $cookies->string("theme"));
        $this->assertSame("compact", $cookies->string("preferences.theme"));
        $this->assertSame("a+b+c", $cookies->string("token"));
        $this->assertSame("hello world", $cookies->string("quoted"));
        $this->assertSame("a=b", $cookies->string("payload"));
        $this->assertFalse($cookies->has("invalid"));
        $this->assertSame(["theme" => "dark"], $cookies->only(["theme"]));
        $this->assertSame("compact", $cookies["preferences.theme"]);
    }

    public function testRequestCookiesAreReadOnly(): void
    {
        $cookies = CookieCollection::fromHeader("theme=dark");

        $this->expectException(\LogicException::class);
        $cookies["theme"] = "light";
    }

    public function testRequestExposesHttpCollectionsAndArrayCompatibility(): void
    {
        $request = new Request(
            "post",
            "/submit",
            ["page" => "3"],
            ["name" => "Atom"],
            "{\"json\":true}",
            ["HTTP_ACCEPT" => "application/json"],
            [
                "avatar" => [
                    "name" => "avatar.png",
                    "tmp_name" => "/tmp/avatar",
                    "size" => 123,
                    "error" => UPLOAD_ERR_OK,
                    "type" => "image/png",
                ],
            ]
        );

        $avatar = $request->files()->file("avatar");

        $this->assertSame("POST", $request->getMethod());
        $this->assertSame("3", $request->query()->string("page"));
        $this->assertSame("Atom", $request->post()->string("name"));
        $this->assertInstanceOf(UploadedFile::class, $avatar);
        $this->assertSame("avatar.png", $avatar->name);
        $this->assertTrue($avatar->isValid());
        $this->assertSame("application/json", $request->headers()->get("Accept"));
        $this->assertSame(["page" => "3"], $request->getQueryParams());
        $this->assertSame(["name" => "Atom"], $request->getParsedBody());
    }

    public function testRequestDefersHeadersAndCookiesUntilNeeded(): void
    {
        $request = new Request("GET", "/", serverParams: [
            "HTTP_HOST" => "example.test",
            "HTTP_COOKIE" => "theme=dark",
        ]);
        $state = (new \ReflectionProperty(Request::class, "requestHeaders"))->getValue($request);
        $headers = new \ReflectionProperty($state, "headers");
        $cookies = new \ReflectionProperty($state, "cookies");

        self::assertSame("example.test", $request->getHost());
        self::assertNull($headers->getValue($state));
        self::assertNull($cookies->getValue($state));

        $request->server()["HTTP_COOKIE"] = "theme=changed";
        self::assertSame("theme=dark", $request->headers()->get("Cookie"));
        self::assertSame($request->headers(), $request->headers());
        self::assertNull($cookies->getValue($state));

        $request->headers()->set("Cookie", "theme=light");
        self::assertSame("dark", $request->cookies()->get("theme"));
        self::assertSame($request->cookies(), $request->cookies());
        self::assertSame("blue", $request->withHeader("Cookie", "theme=blue")->cookies()->get("theme"));
    }

    public function testReadingCookiesFirstUsesExplicitHeaders(): void
    {
        $request = new Request("GET", "/", serverParams: ["HTTP_COOKIE" => "theme=dark"], headers: [
            "cookie" => "theme=light",
            "host" => "example.test",
        ]);

        self::assertSame("light", $request->cookies()->get("theme"));
        self::assertSame("example.test", $request->getHost());
    }

    public function testRequestExposesCookiesParsedFromServerHeaders(): void
    {
        $request = new Request(
            "GET",
            "/",
            serverParams: ["HTTP_COOKIE" => "theme=dark; locale=en%2DGB"]
        );

        $this->assertSame("dark", $request->cookies()->string("theme"));
        $this->assertSame("en-GB", $request->cookies()->string("locale"));
        $this->assertSame("fallback", $request->cookies()->string("missing", "fallback"));
    }

    public function testRequestDetectsDirectHttpsConnections(): void
    {
        $this->assertTrue((new Request("GET", "/", serverParams: ["HTTPS" => "on"]))->isSecure());
        $this->assertTrue((new Request("GET", "/", serverParams: ["SERVER_PORT" => 443]))->isSecure());
        $this->assertFalse((new Request("GET", "/", serverParams: ["SERVER_PORT" => 80]))->isSecure());
    }

    public function testRequestCanCreateCopyWithDifferentMethod(): void
    {
        $request = new Request(
            "POST",
            "/articles",
            ["page" => "2"],
            ["_state" => "abc"],
            serverParams: [
                "REQUEST_METHOD" => "POST",
                "HTTP_X_ATOM_INTENT" => "navigate",
                "HTTP_COOKIE" => "theme=dark",
            ]
        );

        $copy = $request->withMethod("get");

        self::assertSame("POST", $request->server()->get("REQUEST_METHOD"));
        self::assertSame("GET", $copy->server()->get("REQUEST_METHOD"));

        $this->assertSame("POST", $request->getMethod());
        $this->assertSame("GET", $copy->getMethod());
        $this->assertSame("/articles", $copy->getPath());
        $this->assertSame("2", $copy->query()->string("page"));
        $this->assertSame("abc", $copy->post()->string("_state"));
        $this->assertSame("navigate", $copy->headers()->get("X-Atom-Intent"));
        $this->assertSame("dark", $copy->cookies()->string("theme"));
    }

    public function testHeaderCopiesUpdateServerValuesWithoutChangingOriginalRequest(): void
    {
        $request = new Request("GET", "/", serverParams: ["HTTP_HOST" => "old.test"]);
        $copy = $request->withHeader("host", "new.test");

        self::assertSame("new.test", $copy->getHost());
        self::assertSame("new.test", $copy->headers()->get("Host"));
        self::assertSame("new.test", $copy->server()->get("HTTP_HOST"));
        self::assertSame("old.test", $request->getHost());
        self::assertSame("old.test", $request->headers()->get("Host"));

        $removed = $copy->withHeader("HOST", "");
        self::assertFalse($removed->headers()->has("Host"));
        self::assertFalse($removed->server()->has("HTTP_HOST"));
        self::assertSame("", $removed->getHost());
    }

    public function testServerContentHeadersPreferCanonicalKeysInEitherOrder(): void
    {
        $server = [
            "CONTENT_TYPE" => "application/json",
            "HTTP_CONTENT_TYPE" => "text/plain",
            "CONTENT_LENGTH" => "0",
            "HTTP_CONTENT_LENGTH" => "100",
            "HTTP_X_REQUEST_ID" => "abc",
            "REMOTE_ADDR" => "192.0.2.1",
        ];
        foreach ([$server, array_reverse($server)] as $values) {
            $headers = HeaderCollection::fromServer($values);
            self::assertSame("application/json", $headers->get("content-type"));
            self::assertSame("0", $headers->get("Content-Length"));
            self::assertSame("abc", $headers->get("X-Request-Id"));
            self::assertCount(3, $headers);
        }
    }

    public function testContentHeaderAliasesDoNotReappearOnRequestCopies(): void
    {
        $request = new Request("POST", "/", serverParams: [
            "HTTP_CONTENT_TYPE" => "application/json",
            "HTTP_CONTENT_LENGTH" => "42",
        ]);
        $copy = $request->withHeader("content-type", "text/plain")->withHeader("CONTENT-LENGTH", "");
        self::assertSame("text/plain", $copy->server()->get("CONTENT_TYPE"));
        self::assertFalse($copy->server()->has("HTTP_CONTENT_TYPE"));
        self::assertFalse($copy->server()->has("HTTP_CONTENT_LENGTH"));
        self::assertCount(0, $copy->withHeader("Content-Type", "")->headers());
        self::assertCount(0, $request->withServerParams([])->headers());
        self::assertCount(2, $request->headers());
    }

    public function testServerRefreshKeepsUnchangedMultiValueHeadersSeparate(): void
    {
        $request = (new Request("GET", "/"))->withServerParams([], ["X-Tag" => ["one", "two"]]);
        $copy = $request->withServerParams($request->getServerParams() + ["REMOTE_ADDR" => "192.0.2.1"]);

        self::assertSame(["one", "two"], $copy->headers()->all("x-tag"));
        self::assertSame("one, two", $copy->server()->get("HTTP_X_TAG"));
    }

    public function testCopiesPreserveEditedJsonUntilTheBodyFormatChanges(): void
    {
        $request = new Request("POST", "/", body: '{"page":1}', headers: ["Content-Type" => "application/json"]);
        $request->post()["page"] = 2;
        $copy = $request->withHeader("X-Request-Id", "abc")->withMethod("PUT")
            ->withServerParams(["REMOTE_ADDR" => "192.0.2.1"])
            ->withHeader("Content-Type", "application/problem+json");

        self::assertSame(["page" => 2], $copy->getParsedBody());
        self::assertSame('{"page":1}', $copy->getBody());
        $copy->post()["page"] = 3;
        self::assertSame(2, $request->post()->int("page"));

        $plain = $copy->withHeader("Content-Type", "text/plain");
        self::assertSame([], $plain->getParsedBody());
        self::assertSame(["page" => 1], $plain->withHeader("Content-Type", "application/json")->getParsedBody());
    }

    public function testInvalidJsonRemainsInvalidAcrossCopies(): void
    {
        $request = new Request("POST", "/", body: "{", headers: ["Content-Type" => "application/json"]);
        self::assertTrue($request->hasInvalidJsonBody());
        $copy = $request->withMethod("PATCH")->withHeader("X-Request-Id", "abc");
        self::assertTrue($copy->hasInvalidJsonBody());
        self::assertFalse($copy->withHeader("Content-Type", "")->hasInvalidJsonBody());
    }

    public function testServerCopiesRefreshRequestMetadataAndPreserveIndependentHeaders(): void
    {
        $request = new Request("POST", "/", serverParams: [
            "HTTP_HOST" => "old.test",
            "HTTP_COOKIE" => "theme=dark",
        ], headers: ["X-Tag" => ["one", "two"]]);
        $copy = $request->withServerParams([
            "REQUEST_METHOD" => "put",
            "HTTP_HOST" => "new.test",
            "HTTP_COOKIE" => "theme=light",
            "REMOTE_ADDR" => "192.0.2.1",
        ]);

        self::assertSame("PUT", $copy->getMethod());
        self::assertSame("PUT", $copy->server()->get("REQUEST_METHOD"));
        self::assertSame("new.test", $copy->headers()->get("Host"));
        self::assertSame("light", $copy->cookies()->string("theme"));
        self::assertSame(["one", "two"], $copy->headers()->all("X-Tag"));
        self::assertSame("192.0.2.1", $copy->getClientIp());
        $removed = $copy->withServerParams(["REMOTE_ADDR" => "192.0.2.2"]);
        self::assertFalse($removed->headers()->has("Host"));
        self::assertFalse($removed->cookies()->has("theme"));
        self::assertSame(["one", "two"], $removed->headers()->all("X-Tag"));
        self::assertSame("POST", $request->getMethod());
    }

    public function testExplicitHeadersReplaceServerHeadersIncludingAnEmptyList(): void
    {
        $request = new Request("POST", "/", body: '{"id":42}', serverParams: ["HTTP_HOST" => "old.test"]);
        $copy = $request->withServerParams($request->getServerParams(), [
            "Content-Type" => "application/json",
            "Content-Length" => "9",
            "Cookie" => "theme=dark",
        ]);

        self::assertSame("", $copy->getHost());
        self::assertSame("application/json", $copy->server()->get("CONTENT_TYPE"));
        self::assertSame("9", $copy->server()->get("CONTENT_LENGTH"));
        self::assertSame("theme=dark", $copy->server()->get("HTTP_COOKIE"));
        self::assertSame(["id" => 42], $copy->getParsedBody());

        $empty = $copy->withServerParams($copy->getServerParams(), []);
        self::assertSame([], $empty->headers()->toArray());
        self::assertFalse($empty->server()->has("CONTENT_TYPE"));
        self::assertFalse($empty->cookies()->has("theme"));
        self::assertSame([], $empty->getParsedBody());
    }

    public function testFileCollectionSupportsMultipleUploads(): void
    {
        $request = new Request(
            "POST",
            "/upload",
            files: [
                "photos" => [
                    "name" => ["one.png", "two.png"],
                    "tmp_name" => ["/tmp/one", "/tmp/two"],
                    "size" => [10, 20],
                    "error" => [UPLOAD_ERR_OK, UPLOAD_ERR_OK],
                    "type" => ["image/png", "image/png"],
                ],
            ]
        );

        $photos = $request->files()->files("photos");

        $this->assertCount(2, $photos);
        $this->assertSame("one.png", $photos[0]->name);
        $this->assertSame(20, $photos[1]->size);
    }

    public function testNestedUploadsKeepEachFilesMetadataInInputOrder(): void
    {
        $raw = ["photos" => [
            "name" => ["cover" => "a.png", "gallery" => [3 => "b.jpg", 8 => "c.jpg"]],
            "tmp_name" => ["cover" => "/tmp/a", "gallery" => [3 => "/tmp/b", 8 => ""]],
            "size" => ["cover" => 10, "gallery" => [3 => 20, 8 => 0]],
            "error" => ["cover" => UPLOAD_ERR_OK, "gallery" => [3 => UPLOAD_ERR_OK, 8 => UPLOAD_ERR_PARTIAL]],
            "type" => ["cover" => "image/png", "gallery" => [3 => "image/jpeg", 8 => ""]],
        ]];
        $files = (new Request("POST", "/upload", files: $raw))->files();

        self::assertSame($raw, $files->toArray());
        self::assertSame(["a.png", "b.jpg", "c.jpg"], array_column($files->files("photos"), "name"));
        self::assertEquals(new UploadedFile("b.jpg", "/tmp/b", 20, UPLOAD_ERR_OK, "image/jpeg"), $files->files("photos")[1]);
        self::assertSame(UPLOAD_ERR_PARTIAL, $files->files("photos")[2]->error);
    }

    public function testResponseUsesHeaderCollection(): void
    {
        $response = new Response();

        $response
            ->header("Content-Type", "application/json")
            ->addHeader("Set-Cookie", "a=1")
            ->addHeader("Set-Cookie", "b=2");

        $this->assertSame("application/json", $response->headers()->get("content-type"));
        $this->assertSame(["a=1", "b=2"], $response->headers()->all("set-cookie"));
        $this->assertSame([
            "Content-Type" => ["application/json"],
            "Set-Cookie" => ["a=1", "b=2"],
        ], $response->getHeaders());
    }

    public function testResponseHeaderUpdatesRemoveEmptyValuesButKeepZero(): void
    {
        $response = (new Response())
            ->addHeader("X-Token", "first")
            ->addHeader("X-Token", "second")
            ->header("X-Label", "old")
            ->header("x-token", null)
            ->withHeaders(["x-label" => "", "Content-Length" => 0, "X-Count" => "0"]);

        self::assertSame(["Content-Length" => ["0"], "X-Count" => ["0"]], $response->getHeaders());
    }

    public function testCookieBuildsSafeSetCookieHeader(): void
    {
        $cookie = Cookie::create("preferences.theme", "dark mode")
            ->expiresAt(new \DateTimeImmutable("2030-01-02 03:04:05 UTC"))
            ->withMaxAge(3600)
            ->withPath("/admin")
            ->withDomain("example.test")
            ->withSameSite("strict")
            ->withSecure();

        $this->assertSame(
            "preferences.theme=dark%20mode; Expires=Wed, 02 Jan 2030 03:04:05 GMT; Max-Age=3600; " .
            "Path=/admin; Domain=example.test; Secure; HttpOnly; SameSite=Strict",
            $cookie->toHeader()
        );
    }

    public function testSameSiteNoneCookieMustBeSecureWhenSerialized(): void
    {
        $cookie = Cookie::create("cross_site", "allowed")->withSameSite("None");

        $this->expectException(\InvalidArgumentException::class);
        $cookie->toHeader();
    }

    public function testResponseCanSetAndRemoveCookiesDirectly(): void
    {
        $response = new Response();

        $response
            ->cookie(Cookie::create("theme", "dark"))
            ->removeCookie("legacy");

        $headers = $response->headers()->all("Set-Cookie");
        $this->assertSame("theme=dark; Path=/; HttpOnly; SameSite=Lax", $headers[0]);
        $this->assertSame(
            "legacy=; Expires=Thu, 01 Jan 1970 00:00:00 GMT; Max-Age=0; Path=/; HttpOnly; SameSite=Lax",
            $headers[1]
        );
    }

    public function testCookieJarKeepsTheLatestValidCookieAndItsHeaderTogether(): void
    {
        $jar = new CookieJar();
        $latest = Cookie::create("theme", "dark mode");
        $jar->set(Cookie::create("theme", "light"))->set($latest);

        try {
            $jar->set($latest->withSameSite("None"));
            self::fail("Invalid cookies must be rejected when queued.");
        } catch (\InvalidArgumentException) {
            self::assertSame([$latest], $jar->all());
        }

        $response = $jar->apply(new Response());
        self::assertSame([$latest->toHeader()], $response->headers()->all("Set-Cookie"));
        self::assertSame([], $jar->all());
    }

    public function testCookieJarAppliesQueuedCookieToADifferentFinalResponse(): void
    {
        $jar = new CookieJar();
        $otherResponse = new Response($jar);
        $otherResponse->cookie(Cookie::create("theme", "dark"));

        $finalResponse = new Response();
        $jar->apply($finalResponse);

        $this->assertSame([], $otherResponse->headers()->all("Set-Cookie"));
        $this->assertSame(
            ["theme=dark; Path=/; HttpOnly; SameSite=Lax"],
            $finalResponse->headers()->all("Set-Cookie")
        );
        $this->assertTrue($jar->isEmpty());
    }

    public function testContentStreamBuildsResponseContent(): void
    {
        $stream = new ContentStream();

        $stream
            ->write("Hello")
            ->write(" ")
            ->line("Atom")
            ->write("Framework");

        $this->assertSame("Hello Atom" . PHP_EOL . "Framework", $stream->getContents());
        $this->assertSame(strlen($stream->getContents()), $stream->length());

        $stream->replace("Done");

        $this->assertSame("Done", (string) $stream);
        $this->assertFalse($stream->isEmpty());

        $stream->clear();

        $this->assertTrue($stream->isEmpty());
    }

    public function testResponseBodyStreamCanBeUsedDirectly(): void
    {
        $response = new Response();

        $body = $response->body();
        self::assertInstanceOf(ContentStream::class, $body);
        self::assertSame($body, $response->getBody());
        $body->write("Hello")
            ->line(" Atom");

        $response->write("Framework");

        $this->assertSame("Hello Atom" . PHP_EOL . "Framework", $response->getContent());

        $response->content("Replaced");

        $this->assertSame("Replaced", $response->body()->getContents());
    }

    public function testResponseCanStreamContentWithoutBuffering(): void
    {
        $response = new Response();

        $response
            ->header("Content-Type", "application/xml")
            ->stream(function (callable $write): void {
                $write("<?xml version=\"1.0\"?>");
                $write("<items>");
                $write("<item id=\"1\" />");
                $write("</items>");
            });

        $stream = $response->getBody();
        $this->assertInstanceOf(StreamedContent::class, $stream);
        $this->assertSame($stream, $response->body());
        $this->assertSame($stream, $response->getBody());
        $this->assertSame("", $response->getContent());

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertSame("<?xml version=\"1.0\"?><items><item id=\"1\" /></items>", $content);
    }

    public function testWritingAfterStreamingSwitchesBackToBufferedContent(): void
    {
        $response = (new Response())->stream(static function (callable $write): void {
            self::fail("Writing buffered content must discard the stream without running it.");
        });

        $response->write("first")->write(" second");

        self::assertInstanceOf(ContentStream::class, $response->getBody());
        self::assertSame("first second", $response->getContent());
    }

    public function testReplacingStreamWithBufferedContent(): void
    {
        $response = new Response();

        $response->stream(function (callable $write): void {
            $write("streamed");
        });

        $response->content("buffered");

        $this->assertInstanceOf(ContentStream::class, $response->getBody());
        $this->assertSame("buffered", $response->getContent());
    }
}
