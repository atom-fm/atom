<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\PageViewLocator;
use Atom\Page\PageViewLocatorException;
use PHPUnit\Framework\TestCase;

final class PageViewLocatorTest extends TestCase
{
    public function testExplicitConfiguredAndAdjacentTemplates(): void
    {
        $locator = new PageViewLocator();
        $page = new TemplatePage();
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "atom-views-" . bin2hex(random_bytes(8));
        mkdir($directory);
        $configured = $directory . DIRECTORY_SEPARATOR . "TemplatePage.atom.html";
        $custom = $directory . DIRECTORY_SEPARATOR . "custom.atom.html";
        try {
            self::assertSame(__DIR__ . DIRECTORY_SEPARATOR . "PageViewLocatorTest.atom.html", $locator->locate($page, $directory));
            touch($configured);
            touch($custom);
            self::assertSame($configured, $locator->locate($page, $directory));
            $page->file = "custom.atom.html";
            self::assertSame($custom, $locator->locate($page, $directory));
            $page->file = $custom;
            self::assertSame($custom, $locator->locate($page, __DIR__));
            $page->file = "missing.atom.html";
            $this->expectException(PageViewLocatorException::class);
            $locator->locate($page, $directory);
        } finally {
            foreach ([$configured, $custom] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            rmdir($directory);
        }
    }
}

final class TemplatePage
{
    public ?string $file = null;

    public function template(): ?string
    {
        return $this->file;
    }
}
