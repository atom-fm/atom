<?php

declare(strict_types=1);

namespace Atom\Tests\Console;

use Atom\Console\BufferedConsoleOutput;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConsoleTableTest extends TestCase
{
    public function testAlignsHeadersAndRowsWithoutTrailingPadding(): void
    {
        $output = new BufferedConsoleOutput();
        $output->table(["JOB", "COUNT", "STATE"], new \ArrayIterator([
            ["run", 0, "ok"],
            ["long job", null, "in\nqueue"],
            ["test", 12, null],
        ]));

        self::assertSame(implode(PHP_EOL, [
            "JOB       COUNT  STATE",
            "run       0      ok",
            "long job         in queue",
            "test      12",
            "",
        ]), $output->output());
    }

    public function testRejectsRowsWithMissingCells(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new BufferedConsoleOutput())->table(["ID", "NAME"], [[1]]);
    }
}
