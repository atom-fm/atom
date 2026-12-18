<?php

declare(strict_types=1);

namespace Atom\Tests\Http;

use Atom\Http\HttpStatus;
use Atom\Http\Response;
use Atom\Http\StreamWriter;
use JsonException;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ResponseTest extends TestCase
{
    public function testStatusAcceptsEnumsAndCustomCodes(): void
    {
        $response = (new Response())->status(HttpStatus::NotFound);
        self::assertSame(404, $response->getStatus());
        self::assertSame("Not Found", $response->getReasonPhrase());

        self::assertSame($response, $response->status(499));
        self::assertSame(499, $response->getStatus());
    }

    public function testRedirectAcceptsEnumsAndKeepsTheDefaultStatus(): void
    {
        $response = new Response();
        self::assertSame(301, $response->redirect("/new", HttpStatus::MovedPermanently)->getStatus());
        self::assertSame("/new", $response->headers()->get("Location"));
        self::assertSame(303, $response->redirect("/done", 303)->getStatus());
        self::assertSame(302, $response->redirect("/")->getStatus());
    }

    public function testStreamWriterEmitsChunksOnlyWhenSendingContent(): void
    {
        $response = (new Response())->stream(static function (StreamWriter $writer): void {
            $writer->write("Hello")->line(" Atom");
            $writer->write("Done");
        });

        self::assertSame("", $response->getContent());
        $this->expectOutputString("Hello Atom" . PHP_EOL . "Done");
        $response->sendContent();
    }

    public function testJsonReplacesContentAndPreservesStatus(): void
    {
        $response = (new Response())->status(202)->content("previous");

        self::assertSame($response, $response->json(false));
        self::assertSame(202, $response->getStatus());
        self::assertSame("application/json", $response->headers()->get("Content-Type"));
        self::assertSame("false", $response->getContent());
    }

    public function testCreatedReturnsLocationAndJson(): void
    {
        $response = (new Response())->created("/articles/7", ["id" => 7]);

        self::assertSame(201, $response->getStatus());
        self::assertSame("/articles/7", $response->headers()->get("Location"));
        self::assertSame('{"id":7}', $response->getContent());
    }

    #[TestWith(["json"])]
    #[TestWith(["created"])]
    #[TestWith(["notFound"])]
    public function testFailedEncodingLeavesTheResponseUnchanged(string $helper): void
    {
        $response = (new Response())->status(202)->header("Content-Type", "text/plain")->content("previous");
        $this->expectException(JsonException::class);

        try {
            match ($helper) {
                "json" => $response->json(NAN),
                "created" => $response->created("/articles/7", INF),
                "notFound" => $response->notFound("\xFF"),
            };
        } finally {
            self::assertSame(202, $response->getStatus());
            self::assertSame(["Content-Type" => ["text/plain"]], $response->getHeaders());
            self::assertSame("previous", $response->getContent());
        }
    }

    public function testErrorHelpersShareTheSameJsonFormat(): void
    {
        $responses = [
            400 => (new Response())->error(HttpStatus::BadRequest, "Invalid"),
            404 => (new Response())->notFound("Invalid"),
            409 => (new Response())->conflict("Invalid"),
            422 => (new Response())->unprocessableContent("Invalid"),
        ];

        foreach ($responses as $status => $response) {
            self::assertSame($status, $response->getStatus());
            self::assertSame("application/json", $response->headers()->get("Content-Type"));
            self::assertSame('{"error":"Invalid"}', $response->getContent());
        }
    }
}
