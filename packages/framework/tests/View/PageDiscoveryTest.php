<?php

declare(strict_types=1);

namespace Atom\Tests\View;

use Atom\Tests\View\PageFixtures\ArticleListPage;
use Atom\Tests\View\PageFixtures\RepeatRoutePage;
use Atom\Page\PageDiscovery;
use Atom\Page\PageDiscoveryException;
use Atom\Page\PageActionHandler;
use Atom\Page\PageRegistry;
use Atom\Page\PageRouteCache;
use Atom\Page\PageRouteRegistrar;
use Atom\Router\RouteMatcher;
use Atom\Router\Router;
use Atom\Support\Paths;
use PHPUnit\Framework\TestCase;

final class PageDiscoveryTest extends TestCase
{
    public function testDiscoversPageDescriptorsFromDirectory(): void
    {
        $descriptors = (new PageDiscovery())->discover(__DIR__ . "/PageFixtures");

        $byPath = [];
        foreach ($descriptors as $descriptor) {
            $byPath[$descriptor->path] = $descriptor;
        }

        $this->assertArrayHasKey("/articles", $byPath);
        $this->assertSame(ArticleListPage::class, $byPath["/articles"]->pageClass);
        $this->assertSame("articles.index", $byPath["/articles"]->name);
        $this->assertSame("Articles", $byPath["/articles"]->title);
        $this->assertSame("Browse and refresh articles.", $byPath["/articles"]->description);
        $this->assertArrayHasKey("/first", $byPath);
        $this->assertSame(RepeatRoutePage::class, $byPath["/first"]->pageClass);
        $this->assertSame("first", $byPath["/first"]->name);
        $this->assertArrayHasKey("/second", $byPath);
        $this->assertSame("second", $byPath["/second"]->name);
    }

    public function testDiscoveryOnlyIncludesPagesDeclaredInTheDirectoryOnEveryScan(): void
    {
        $discovery = new PageDiscovery();
        $directory = __DIR__ . "/DiscoveryFixtures/Pages";
        $first = $discovery->discover($directory);
        self::assertSame(["/local"], array_column($first, "path"));
        self::assertEquals($first, $discovery->discover($directory));
    }

    public function testCachePreservesPageGetAndActionRoutes(): void
    {
        $root = sys_get_temp_dir() . "/atom-page-routes-" . bin2hex(random_bytes(8));
        $directory = "@pages";
        $liveDirectory = __DIR__ . "/DiscoveryFixtures/Pages";
        $pages = (new PageRegistry())->directory($liveDirectory)->directory($directory, "/docs");
        $paths = (new Paths($root))->alias("pages", __DIR__ . "/PageFixtures");

        try {
            (new PageRouteCache())->build($pages, $paths);
            $cache = PageRouteCache::load($paths);
            self::assertArrayNotHasKey($liveDirectory, $cache);
            [, $methods] = $cache[$directory];

            // Cached directories must not require a filesystem scan.
            $paths->alias("pages", $root . "/missing");
            $router = new Router();
            (new PageRouteRegistrar())->registerDirectories($router, $pages->directories(), $paths, useCache: true);

            $matcher = new RouteMatcher($router);
            self::assertTrue($matcher->match("GET", "/local")->isFound());
            $get = $matcher->match("GET", "/docs/articles");
            $post = $matcher->match("POST", "/docs/articles");
            $this->assertTrue($get->isFound());
            $this->assertTrue($post->isFound());
            $this->assertSame(PageActionHandler::class, $post->matchedRoute->getRouteAction()->controllerType);
            $this->assertSame(["POST"], $methods[ArticleListPage::class]);
            $this->assertTrue($matcher->match("GET", "/docs/second")->isFound());

            (new PageRouteCache())->build(new PageRegistry(), $paths);
            self::assertSame([], PageRouteCache::load($paths));
        } finally {
            if (is_file($paths->resolve(PageRouteCache::FILE))) {
                unlink($paths->resolve(PageRouteCache::FILE));
            }
            if (is_dir($root . "/storage")) {
                rmdir($root . "/storage");
                rmdir($root);
            }
        }
    }

    public function testMissingCacheFallsBackToLiveDiscovery(): void
    {
        $paths = new Paths(sys_get_temp_dir() . "/atom-no-cache-" . bin2hex(random_bytes(8)));
        $pages = (new PageRegistry())->directory(__DIR__ . "/PageFixtures", "/docs");
        $router = new Router();
        (new PageRouteRegistrar())->registerDirectories($router, $pages->directories(), $paths, useCache: true);

        self::assertTrue((new RouteMatcher($router))->match("POST", "/docs/articles")->isFound());
    }

    public function testThrowsForMissingDirectory(): void
    {
        $this->expectException(PageDiscoveryException::class);

        (new PageDiscovery())->discover(__DIR__ . "/MissingPages");
    }
}
