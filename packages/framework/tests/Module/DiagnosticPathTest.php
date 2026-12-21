<?php

declare(strict_types=1);

namespace Atom\Tests\Module;

use Atom\Modules\DevTools\ViewLog;
use Atom\Modules\DiagnosticPath;
use PHPUnit\Framework\TestCase;

final class DiagnosticPathTest extends TestCase
{
    public function testVendorDetectionStartsAtTheProjectBoundary(): void
    {
        $root = "C:\\vendor\\app\\";
        $path = new DiagnosticPath("C:/vendor/app/src\\Page.php", $root);
        self::assertSame("C:/vendor/app/src/Page.php", $path->file);
        self::assertSame("src/Page.php", $path->relative);
        self::assertTrue($path->isApplicationFile());
        self::assertFalse((new DiagnosticPath("C:/vendor/app/vendor/lib/File.php", $root))->isApplicationFile());

        $sibling = new DiagnosticPath("C:/vendor/app-extra/Page.php", $root);
        self::assertNull($sibling->relative);
        self::assertFalse($sibling->isApplicationFile());
    }

    public function testFramesWithoutAProjectRoot(): void
    {
        self::assertTrue((new DiagnosticPath(__FILE__))->isApplicationFile());
        self::assertFalse((new DiagnosticPath(""))->isApplicationFile());
        self::assertFalse((new DiagnosticPath("vendor/lib/File.php"))->isApplicationFile());
        self::assertFalse((new DiagnosticPath(dirname(__DIR__, 2) . "/src/Application.php"))->isApplicationFile());
    }

    public function testViewLogGroupsMixedSeparatorsAndKeepsExternalPaths(): void
    {
        $views = new ViewLog("C:\\app");
        $views->cacheLookup("C:\\app\\views\\Item.atom.html", true);
        $views->templateRendered("C:/app/views/Item.atom.html", 1.0);
        $views->templateRendered("C:\\shared\\Item.atom.html", 2.0);

        self::assertSame(["views/Item.atom.html", "C:/shared/Item.atom.html"], array_keys($views->templates));
        self::assertSame(1, $views->templates["views/Item.atom.html"]["hits"]);
        self::assertSame(1, $views->templates["views/Item.atom.html"]["count"]);
    }
}
