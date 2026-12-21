<?php

declare(strict_types=1);

namespace Atom\Tests\Console;

use Atom\Application;
use Atom\Console\BufferedConsoleOutput;
use Atom\Http\CorsMiddleware;
use Atom\Http\RequestIdMiddleware;
use Atom\Http\RequestIdOptions;
use Atom\Page\PageRouteMetadata;
use Atom\Router\Route;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use Atom\Tests\Page\PageFixtures\HelloPage;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RouteCommandsTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
    }

    public function testListsFullPathsAndHandlersInRegistrationOrder(): void
    {
        $output = $this->listRoutes();
        self::assertSame([
            "METHOD PATH NAME HANDLER",
            "GET / home Closure",
            "GET|POST /api/articles articles RouteCommandsTest::index",
            "POST /api/upload RouteCommandsTest",
            "POST /hello HelloPage",
        ], array_map(static fn(string $line) => preg_replace('/ +/', ' ', $line), explode(PHP_EOL, trim($output))));
    }

    public function testCombinesMethodAndPrefixFilters(): void
    {
        $output = $this->listRoutes("--method=get", "--path=/api");
        self::assertStringContainsString("GET|POST  /api/articles", $output);
        self::assertCount(2, explode(PHP_EOL, trim($output)));
    }

    public function testNoMatchesIsSuccessful(): void
    {
        self::assertSame("No routes found." . PHP_EOL, $this->listRoutes("--path=/missing"));
    }

    public function testCheckReportsDuplicatesNameConflictsAndShadowingPerMethod(): void
    {
        $app = new Application();
        $app->initialize();
        $api = new Router("/api");
        $app->getRouter()->add($api);
        $api->add(RouteEntry::get("/articles/{id}", self::class)->name("show"));
        $api->add(RouteEntry::create(["get", "POST"], "/articles/{slug}", self::class));
        $api->add(RouteEntry::get("/articles/new", self::class)->name("create"));
        $api->add(RouteEntry::post("/other", self::class)->name("show"));
        $api->add(RouteEntry::post("/other/", self::class));

        $output = new BufferedConsoleOutput();
        self::assertSame(1, $app->getConsole()->run(["atom", "routes:check"], $output));
        self::assertSame([
            "ISSUE METHOD PATH NAME EARLIER PATH",
            "Duplicate GET /api/articles/{slug} /api/articles/{id}",
            "Shadowed GET /api/articles/new create /api/articles/{id}",
            "Conflicting name POST /api/other show /api/articles/{id}",
            "Duplicate POST /api/other/ /api/other",
        ], explode(PHP_EOL, trim(preg_replace('/ +/', ' ', $output->output()))));
    }

    public function testCheckAllowsSharedNamesOnOnePathAndReachableOverlaps(): void
    {
        $app = new Application();
        $app->initialize();
        $router = $app->getRouter();
        $router->add(RouteEntry::get("/articles/new", self::class)->name("create"));
        $router->add(RouteEntry::post("/articles/new", self::class)->name("create"));
        $router->add(RouteEntry::get("/articles/{id}", self::class));
        $router->add(RouteEntry::get("/{section}/edit", self::class));
        $router->add(RouteEntry::get("/articles/{path*}", self::class));

        $output = new BufferedConsoleOutput();
        self::assertSame(0, $app->getConsole()->run(["atom", "routes:check"], $output));
        self::assertSame("No route conflicts found." . PHP_EOL, $output->output());
    }

    #[TestWith(["/files/{path*}", "/files", null])]
    #[TestWith(["/files/{path*}", "/files/{other*}", "Duplicate"])]
    #[TestWith(["/files/{path*}", "/files/a//b", null])]
    #[TestWith(["/files/{path*}", "/files/{id}/edit", null])]
    #[TestWith(["/files/{path*}", "/files/{id}", "Shadowed"])]
    #[TestWith(["/files/{path*}", "/files/{id}/{rest*}", null])]
    #[TestWith(["/files/{path*}", "/files/{rest*}/{id}/edit", null])]
    #[TestWith(["/files/{path*}/{id}/edit", "/files/a/{id}/edit", "Shadowed"])]
    #[TestWith(["/files/{path*}/edit", "/files/a/b/edit", "Shadowed"])]
    #[TestWith(["/files/{path*}/edit", "/files/a/{rest*}/edit", "Shadowed"])]
    #[TestWith(["/files/{path*}/edit", "/files/a/{rest*}", null])]
    #[TestWith(["/files/{path*}/edit", "/files/edit", null])]
    #[TestWith(["/files/{path*}/edit", "/files/a/{action}", null])]
    #[TestWith(["/{section}/{id}", "/files/{id}", "Shadowed"])]
    public function testCheckRequiresFullCoverage(string $first, string $second, ?string $issue): void
    {
        $app = new Application();
        $app->initialize();
        $app->getRouter()->add(RouteEntry::get($first, self::class));
        $app->getRouter()->add(RouteEntry::get($second, self::class));

        $output = new BufferedConsoleOutput();
        $code = $app->getConsole()->run(["atom", "routes:check"], $output);
        self::assertSame($issue === null ? 0 : 1, $code, $output->errors());
        self::assertStringContainsString($issue ?? "No route conflicts found.", $output->output());
    }

    #[TestWith(["/api/files/a%2Fb?id=other"])]
    #[TestWith(["/api/files/a%2Fb#preview"])]
    #[TestWith(["https://localhost:8443/api/files/a%2Fb?id=other#preview"])]
    public function testMatchInspectsParametersAndMiddlewareWithoutDispatching(string $path): void
    {
        $app = new Application();
        $app->initialize();
        $app->getMiddlewares()->add(new RequestIdMiddleware(new RequestIdOptions()));
        $api = (new Router("/api"))->middleware(CorsMiddleware::class);
        $app->getRouter()->add($api);
        $api->add(RouteEntry::get("/files/{id}", static fn() => self::fail("Handler executed"))->name("files.show"));

        $output = new BufferedConsoleOutput();
        $code = $app->getConsole()->run(["atom", "routes:match", "get", $path], $output);

        self::assertSame(0, $code, $output->errors());
        self::assertSame(implode(PHP_EOL, [
            "METHOD PATH NAME HANDLER",
            "GET /api/files/{id} files.show Closure",
            "",
            "PARAMETER VALUE",
            "id a/b",
            "",
            "SCOPE MIDDLEWARE",
            "Global RequestIdMiddleware",
            "Route CorsMiddleware",
            "",
        ]), preg_replace('/ +/', ' ', $output->output()));
    }

    public function testMatchUsesRootForHostOnlyUrlsAndRejectsMalformedUrls(): void
    {
        $app = new Application();
        $app->initialize();
        $app->getRouter()->add(RouteEntry::get("/", self::class)->name("home"));
        $console = $app->getConsole();

        $output = new BufferedConsoleOutput();
        self::assertSame(0, $console->run(["atom", "routes:match", "GET", "http://localhost:8000"], $output));
        self::assertStringContainsString("home", $output->output());

        $invalid = new BufferedConsoleOutput();
        self::assertSame(1, $console->run(["atom", "routes:match", "GET", "https:///bad"], $invalid));
        self::assertStringContainsString("Invalid URL", $invalid->errors());
    }

    public function testMatchDistinguishesMissingPathsFromUnsupportedMethods(): void
    {
        $app = new Application();
        $app->initialize();
        $app->getRouter()->add(RouteEntry::create(["GET", "POST"], "/items", self::class));
        $console = $app->getConsole();

        $missing = new BufferedConsoleOutput();
        self::assertSame(1, $console->run(["atom", "routes:match", "GET", "/missing"], $missing));
        self::assertSame("404 Not Found for GET /missing" . PHP_EOL, $missing->errors());
        self::assertSame("", $missing->output());

        $unsupported = new BufferedConsoleOutput();
        self::assertSame(1, $console->run(["atom", "routes:match", "DELETE", "/items"], $unsupported));
        self::assertSame("405 Method Not Allowed for DELETE /items" . PHP_EOL . "Allow: GET, POST" . PHP_EOL, $unsupported->errors());
        self::assertSame("", $unsupported->output());
    }

    private function listRoutes(string ...$options): string
    {
        $app = new Application();
        $app->initialize();
        $router = $app->getRouter();
        $router->add(RouteEntry::get("/", static fn() => "home")->name("home"));
        $api = new Router("/api");
        $router->add($api);
        $api->add(RouteEntry::create(["GET", "POST"], "/articles", [self::class, "index"])->name("articles"));
        $api->add(RouteEntry::post("/upload", self::class));
        $router->add(RouteEntry::post("/hello", static fn() => "hello")->metadata(new PageRouteMetadata(HelloPage::class)));

        $output = new BufferedConsoleOutput();
        self::assertSame(0, $app->getConsole()->run(["atom", "routes:list", ...$options], $output), $output->errors());
        return $output->output();
    }
}
