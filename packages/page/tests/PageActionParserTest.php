<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\InvalidPageActionInputException;
use Atom\Page\PageActionParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageActionParserTest extends TestCase
{
    public function testParsesBareActionName(): void
    {
        $call = (new PageActionParser())->parse(" save ");

        self::assertSame("save", $call->name);
        self::assertSame([], $call->targetPath);
        self::assertSame([], $call->arguments);
    }

    public function testParsesTypedAndQuotedActionArguments(): void
    {
        $parser = new PageActionParser();
        $call = $parser->parse('quantity.add(2, "a,b", true, false, null, 1.5)');

        self::assertSame("quantity.add", $call->fullName());
        self::assertSame(["quantity"], $call->targetPath);
        self::assertSame([2, "a,b", true, false, null, 1.5], $call->arguments);
    }

    #[DataProvider("malformedExpressions")]
    public function testRejectsMalformedActionExpression(string $expression): void
    {
        $this->expectException(InvalidPageActionInputException::class);
        (new PageActionParser())->parse($expression);
    }

    public static function malformedExpressions(): iterable
    {
        yield "empty argument" => ["add(1,,2)"];
        yield "unclosed quote" => ['add("unclosed)'];
    }
}
