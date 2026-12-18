<?php

declare(strict_types=1);

namespace Atom\Tests\Http;

use Atom\Http\HttpStatus;
use Atom\Http\Response;
use PHPUnit\Framework\TestCase;

final class HttpStatusTest extends TestCase
{
    public function testEveryAssignedStatusHasAReasonPhrase(): void
    {
        $codes = [
            ...range(100, 104),
            ...range(200, 208), 226,
            ...range(300, 305), 307, 308,
            ...range(400, 417), ...range(421, 426), 428, 429, 431, 451,
            ...range(500, 508), 510, 511,
        ];

        self::assertSame($codes, array_column(HttpStatus::cases(), "value"));
        foreach (HttpStatus::cases() as $status) {
            self::assertNotSame("", $status->reasonPhrase(), $status->name);
        }
    }

    public function testResponsePreservesPunctuationAndAcronyms(): void
    {
        $response = new Response();
        self::assertSame("Early Hints", $response->status(HttpStatus::EarlyHints)->getReasonPhrase());
        self::assertSame("Multi-Status", $response->status(HttpStatus::MultiStatus)->getReasonPhrase());
        self::assertSame("See Other", $response->redirect("/", HttpStatus::SeeOther)->getReasonPhrase());
        self::assertSame("URI Too Long", $response->status(HttpStatus::UriTooLong)->getReasonPhrase());
        self::assertSame("HTTP Version Not Supported", $response->status(505)->getReasonPhrase());
        self::assertSame("", $response->status(499)->getReasonPhrase());
    }
}
