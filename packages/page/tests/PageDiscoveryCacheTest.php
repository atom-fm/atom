<?php

declare(strict_types=1);

namespace Atom\Page\Tests;

use Atom\Page\PageDiscoveryCache;
use Atom\Page\Tests\Routes\Article;
use Atom\Page\Tests\Routes\BasePage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PageDiscoveryCacheTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . "/atom-plans-" . bin2hex(random_bytes(8));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . "/*") as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function testWarmRoutesKeepBindingsVerbsAndMetadataWithoutDiscovery(): void
    {
        $cache = new PageDiscoveryCache($this->directory);
        $directories = [__DIR__ . "/routes", $this->directory];
        $cold = $cache->routes($directories, BasePage::class);
        $probe = $this->directory . "/probe.php";
        file_put_contents($probe, '<?php throw new RuntimeException("scanned");');
        $warm = $cache->routes($directories, BasePage::class);
        self::assertSame(json_encode($cold), json_encode($warm));
        self::assertCount(1, glob($this->directory . "/*.json"));
        self::assertSame([], $warm[1]->actionMethods);
        self::assertSame(["POST"], $warm[0]->actionMethods);
        self::assertSame("Article", $warm[0]->descriptor->title);
        self::assertSame(Article::class, $warm[0]->pageClass());
        $page = new Article();
        $warm[0]->parameters($page, ["id" => "42"], ["q" => "steel"])->bind($page);
        self::assertSame(42, $page->id);
        self::assertSame("steel", $page->query);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("scanned");
        (new PageDiscoveryCache())->routes($directories, BasePage::class);
    }

    public function testSeparateKeysAndRecoveryFromAnInterruptedWrite(): void
    {
        $cache = new PageDiscoveryCache($this->directory);
        $paths = [__DIR__ . "/routes"];
        self::assertCount(2, $cache->routes($paths, BasePage::class));
        $file = glob($this->directory . "/*.json")[0];
        file_put_contents($file, "{");
        self::assertCount(2, $cache->routes($paths, BasePage::class));
        self::assertJson(file_get_contents($file));
        self::assertSame([], $cache->routes($paths, Article::class));
        self::assertSame([], $cache->routes([$this->directory], BasePage::class));
        self::assertCount(3, glob($this->directory . "/*.json"));
    }
}
