<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\PageActionDiscovery;
use Atom\Page\PageDiscovery;
use Atom\Page\Tests\Routes\Article;
use Atom\Page\Tests\Routes\BasePage;
use PHPUnit\Framework\TestCase;

final class PageDiscoveryTest extends TestCase
{
    public function testAdapterCanSelectItsOwnBaseClassAndDiscoverNestedActions(): void
    {
        $discovery = new PageDiscovery();
        $pages = $discovery->discover(__DIR__ . "/routes", BasePage::class);
        self::assertSame(["/articles", "/articles/{id}"], array_column($pages, "path"));
        self::assertSame(Article::class, $pages[0]->pageClass);
        self::assertSame("articles", $pages[0]->name);
        self::assertFalse($pages[0]->actions);
        self::assertSame("Article", $pages[1]->title);
        self::assertTrue($pages[1]->actions);
        self::assertSame(["POST"], (new PageActionDiscovery())->methods($pages[1]->pageClass));
        self::assertCount(3, $discovery->discover(__DIR__ . "/routes"));
    }
}
