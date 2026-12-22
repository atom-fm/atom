<?php

declare(strict_types=1);

namespace Atom\Tests\Module;

use Atom\Application;
use Atom\Database\Connection;
use Atom\Di\ServiceProviderRegistry;
use Atom\Diagnostics\DiagnosticCapture;
use Atom\Diagnostics\DiagnosticMiddleware;
use Atom\Diagnostics\DiagnosticStore;
use Atom\Diagnostics\QueryLog;
use Atom\Diagnostics\RequestProfile;
use Atom\Diagnostics\ViewLog;
use Atom\Http\HttpException;
use Atom\Http\MiddlewareInterface;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use Atom\Logging\Log;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Modules\Client\Client;
use Atom\Modules\DevTools\DevTools;
use Atom\Modules\Diagnostics\Diagnostics;
use Atom\Modules\Tabler\Tabler;
use Atom\Orm\PdoConnection;
use Atom\Page\PageServices;
use Atom\Router\Route;
use Atom\View\Templates;
use PDO;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class DiagnosticsModuleTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . "/atom-diag-" . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
        gc_collect_cycles();
        if (is_dir($this->directory)) {
            foreach (glob($this->directory . "/*") ?: [] as $file) {
                unlink($file);
            }
            rmdir($this->directory);
        }
    }

    private function dashboard(string $database = ":memory:"): Application
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(PageServices::class);
            }
        };
        $app->initialize();
        $app->registerModule(DevTools::module());
        $app->registerModule(new class implements ModuleInterface {
            public function register(ModuleContext $context): void
            {
                Tabler::register($context);
            }
        }, "/other");
        $app->registerModule(Diagnostics::module(database: $database), "/tools/inspect");
        return $app;
    }

    public function testDashboardEnhancesNavigationWithoutRequiringASeparateClientModule(): void
    {
        $app = $this->dashboard();
        $get = static fn(string $path) => $app->handle(new Request("GET", $path, serverParams: ["REMOTE_ADDR" => "::1"]));
        $base = "/tools/inspect";
        $html = $get($base)->getContent();
        foreach (["atom.js", "morphdom.js", "atom-morphdom.js"] as $script) {
            $asset = Client::DEFAULT_RESOURCE_PATH . "/" . $script;
            self::assertSame(1, substr_count($html, 'src="' . $asset . '?v='));
            self::assertSame(200, $get($asset)->getStatus());
        }
        foreach (["requests", "slow-queries", "logs", "exceptions"] as $section) {
            self::assertStringContainsString('<a atom:navigate href="' . $base . "/" . $section . '?range=24h"', $html);
            $list = $get($base . "/" . $section)->getContent();
            self::assertMatchesRegularExpression('/<form [^>]*method="get"[^>]*atom:navigate/', $list);
            self::assertStringContainsString('href="?range=24h" atom:navigate>Clear', $list);
        }
        self::assertSame([], $app->getInjector()->get(DiagnosticStore::class)->requests());
        $app->registerModule(Client::module());
        $routes = array_filter(iterator_to_array($app->getRouter()->routes(), false),
            static fn($route) => str_starts_with($route->getFullPath(), Client::DEFAULT_RESOURCE_PATH . "/"));
        self::assertCount(1, $routes);
    }

    #[TestWith(["/demo", "/demo/index.php"])]
    #[TestWith(["/my%20app", "/my app/index.php"])]
    public function testDashboardPreservesApplicationPrefixAndModuleMount(string $prefix, string $script): void
    {
        $app = $this->dashboard();
        Route::get("/ping", static fn(): string => "pong");
        $get = static fn(string $path) => $app->handle(new Request("GET", $path, serverParams: [
            "REMOTE_ADDR" => "::1", "SCRIPT_NAME" => $script,
        ]));
        $get($prefix . "/ping");
        $base = $prefix . "/tools/inspect";
        $html = $get($base)->getContent();
        self::assertStringContainsString('href="' . $base . '/requests?range=24h"', $html);
        foreach ([$prefix . Tabler::STYLESHEET, $base . "/resources/diagnostics.css", $base . "/resources/pulse.svg"] as $asset) {
            self::assertStringContainsString('href="' . $asset . '"', $html);
            self::assertSame(200, $get($asset)->getStatus());
        }
        foreach (["atom.js", "morphdom.js", "atom-morphdom.js"] as $file) {
            $asset = $prefix . Client::DEFAULT_RESOURCE_PATH . "/" . $file;
            self::assertStringContainsString('src="' . $asset . '?v=', $html);
            self::assertSame(200, $get($asset)->getStatus());
        }
        $list = $get($base . "/requests")->getContent();
        self::assertStringContainsString('href="' . $base . '/requests/1?range=24h"', $list);
        $detail = $get($base . "/requests/1")->getContent();
        self::assertStringContainsString('href="' . $base . '/requests?range=24h"', $detail);
    }

    public function testOverviewIsLocalReadOnlyAndExcludesItsOwnTraffic(): void
    {
        $app = $this->dashboard();
        $assets = array_filter(iterator_to_array($app->getRouter()->routes(), false),
            static fn($route) => str_starts_with($route->getFullPath(), "/atom/tabler/"));
        self::assertCount(1, $assets);
        self::assertSame([Tabler::class], reset($assets)->getOwnMiddlewares());
        $local = ["REMOTE_ADDR" => "127.0.0.1"];
        $get = static fn(string $path, array $query = []) => $app->handle(new Request("GET", $path, $query, serverParams: $local));
        $base = "/tools/inspect";
        $empty = $get($base);
        self::assertSame(200, $empty->getStatus());
        self::assertSame("private, no-store", $empty->headers()->get("Cache-Control"));
        self::assertStringContainsString("No requests in the last 24h", $empty->getContent());
        self::assertStringNotContainsString('class="charts"', $empty->getContent());
        self::assertStringContainsString(Tabler::STYLESHEET, $empty->getContent());
        self::assertStringContainsString($base . "/resources/diagnostics.css", $empty->getContent());
        self::assertSame(200, $get($base . "/resources/diagnostics.css")->getStatus());
        $css = $get(Tabler::STYLESHEET);
        self::assertSame("public, max-age=31536000, immutable", $css->headers()->get("Cache-Control"));
        self::assertStringContainsString(".table-responsive", $css->getContent());
        self::assertSame(403, $app->handle(new Request("GET", $base, serverParams: ["REMOTE_ADDR" => "192.0.2.1"]))->getStatus());
        $forwarded = new Request("GET", $base, serverParams: $local, headers: ["X-Forwarded-For" => "192.0.2.1"]);
        self::assertSame(403, $app->handle($forwarded)->getStatus());

        $store = $app->getInjector()->get(DiagnosticStore::class);
        self::assertSame([], $store->requests());
        $store->record(new RequestProfile(__DIR__, null), "GET", "/<script>", 503);
        $html = $get($base, ["range" => "1h"])->getContent();
        self::assertStringContainsString("/&lt;script&gt;", $html);
        self::assertStringContainsString("503", $html);
        self::assertStringContainsString('href="?range=1h" aria-current="true"', $html);
        self::assertCount(1, $store->requests());
    }

    public function testRequestFiltersApplyBeforePaginationAndSurviveDetailNavigation(): void
    {
        $app = $this->dashboard();
        $base = "/tools/inspect/requests";
        $get = static fn(array $query, string $suffix = "") => $app->handle(new Request(
            "GET", $base . $suffix, $query, serverParams: ["REMOTE_ADDR" => "127.0.0.1"]
        ))->getContent();
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $profile = new RequestProfile(__DIR__, null);
        for ($i = 1; $i <= 21; $i++) {
            $store->record($profile, "POST", "/articles/{id}", 201);
        }
        $store->record($profile, "GET", "/articles/{id}", 201);
        $store->record($profile, "POST", "/articles/{id}", 422);
        $store->record($profile, "POST", "/other_%", 201);
        $store->record($profile, "GET", null, 404);

        $filters = ["range" => "1h", "route" => "ARTic", "method" => "post", "status" => "201"];
        $html = $get($filters);
        $query = "range=1h&amp;route=ARTic&amp;method=POST&amp;status=201";
        self::assertSame(20, substr_count($html, "/articles/{id}"));
        self::assertMatchesRegularExpression('/<a atom:navigate [^>]*>Older<\/a>/', $html);
        self::assertStringContainsString('<option value="POST" selected>', $html);
        self::assertStringContainsString('<option value="201" selected>', $html);
        self::assertStringContainsString('<option value="422">', $html);
        self::assertStringContainsString("?{$query}&amp;page=2", $html);
        self::assertStringContainsString("?range=24h&amp;route=ARTic&amp;method=POST&amp;status=201", $html);
        $older = $filters + ["page" => 2];
        self::assertMatchesRegularExpression('/<a atom:navigate [^>]*>Newer<\/a>/', $get($older));
        self::assertStringContainsString("{$base}/1?{$query}&amp;page=2", $get($older));
        self::assertStringContainsString("{$base}?{$query}&amp;page=2", $get($older, "/1"));
        self::assertStringContainsString("No matching requests", $get(["method" => "GET", "status" => 422]));
        self::assertStringContainsString("Unmatched", $get(["status" => 404]));
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;"', $get(["route" => '"><script>']));
        self::assertSame(["/other_%"], array_column($store->recentRequests(0, microtime(true), route: "_%"), "route"));
        self::assertSame([], $store->requestFilterOptions(1, 2));
    }

    public function testRequestHistoryLinksToIsolatedDetailsAndPreservesPagination(): void
    {
        $app = $this->dashboard();
        $base = "/tools/inspect/requests";
        $get = static fn(string $path, int $page = 1) => $app->handle(new Request("GET", $path,
            ["range" => "7d", "page" => $page], serverParams: ["REMOTE_ADDR" => "127.0.0.1"]));
        self::assertStringContainsString("No requests in the last 7d", $get($base)->getContent());
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $queries = new QueryLog(__DIR__, 100, false);
        $queries->record("SELECT '<item>'", 130);
        $profile = new RequestProfile(__DIR__, $queries);
        $profile->logs->warning("Target log", ["token" => "private-token", "number" => 42]);
        $profile->logs->exception(new RuntimeException("private-message"), "target-ref");
        $store->record($profile, "POST", "/items/{id}", 503);
        $other = new RequestProfile(__DIR__, null);
        $other->logs->error("Other log");
        $other->logs->exception(new RuntimeException(), "other-ref");
        $store->record($other, "GET", "/other", 500);
        for ($i = 0; $i < 19; $i++) {
            $store->record(new RequestProfile(__DIR__, null), "GET", null, 404);
        }
        self::assertStringContainsString("?range=7d&amp;page=2", $get($base)->getContent());
        self::assertStringContainsString("{$base}/1?range=7d&amp;page=2", $get($base, 2)->getContent());
        self::assertSame(1, $store->recentRequests(0, microtime(true), 1, 20)[0]["exception_count"]);
        foreach (["logs", "slow-queries", "exceptions"] as $section) {
            self::assertStringContainsString("{$base}/1?range=7d", $get("/tools/inspect/{$section}")->getContent());
        }
        $details = $get("{$base}/1", 2);
        self::assertSame(200, $details->getStatus());
        self::assertSame("private, no-store", $details->headers()->get("Cache-Control"));
        $html = $details->getContent();
        foreach (["{$base}?range=7d&amp;page=2", "POST /items/{id}", "503", "SELECT", "&lt;item&gt;", "130.00 ms",
            "Target log", "[redacted]", "42", "RuntimeException", "target-ref", "DiagnosticsModuleTest.php:"] as $value) {
            self::assertStringContainsString($value, $html);
        }
        foreach (["private-", "Other log", "other-ref", "/other"] as $value) {
            self::assertStringNotContainsString($value, $html);
        }
        $empty = $get("{$base}/3")->getContent();
        self::assertStringContainsString("No slow queries recorded", $empty);
        self::assertStringContainsString("No log messages recorded", $empty);
        self::assertStringContainsString("No exceptions recorded", $empty);
        self::assertSame(403, $app->handle(new Request("GET", "{$base}/1"))->getStatus());
        self::assertSame(404, $get("{$base}/1abc")->getStatus());
        self::assertCount(21, $store->requests());
        $store->clear();
        self::assertSame(404, $get("{$base}/1")->getStatus());
    }

    public function testLogsFilterBeforePaginationAndEscapeMessagesAndContext(): void
    {
        $app = $this->dashboard();
        $path = "/tools/inspect/logs";
        $get = static fn(array $query = []) => $app->handle(new Request("GET", $path, $query,
            serverParams: ["REMOTE_ADDR" => "127.0.0.1"]));
        self::assertStringContainsString("No log messages in the last 24h", $get()->getContent());
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $profile = new RequestProfile(__DIR__, null);
        for ($i = 1; $i <= 20; $i++) {
            $profile->logs->warning("Retry #{$i}.");
        }
        $profile->logs->warning("Check <script>", ["token" => "secret-token", "item" => "<tag>"]);
        $profile->logs->error("Connection failed");
        $store->record($profile, "GET", "/items", 500);

        self::assertSame(403, $app->handle(new Request("GET", $path))->getStatus());
        $filter = ["level" => "warning", "range" => "1h"];
        $response = $get($filter);
        self::assertSame("private, no-store", $response->headers()->get("Cache-Control"));
        $html = $response->getContent();
        self::assertSame(20, substr_count($html, "<article>"));
        self::assertStringContainsString("Check &lt;script&gt;", $html);
        self::assertStringContainsString($profile->logs->entries[20]["timestamp"], $html);
        self::assertStringContainsString("&lt;tag&gt;", $html);
        self::assertStringContainsString("[redacted]", $html);
        self::assertStringNotContainsString("secret-token", $html);
        self::assertSame(1, substr_count($html, "<details>"));
        self::assertStringNotContainsString("Connection failed", $html);
        self::assertStringContainsString('?range=7d&amp;level=warning', $html);
        self::assertStringContainsString('?range=1h&amp;level=warning&amp;page=2', $html);
        $older = $get($filter + ["page" => 2])->getContent();
        self::assertSame(1, substr_count($older, "<article>"));
        self::assertStringContainsString("Retry #1.", $older);
        self::assertStringContainsString("Connection failed", $get(["level" => "invalid"])->getContent());
        self::assertStringContainsString("No messages at the alert level", $get(["level" => "alert"])->getContent());
        self::assertCount(1, $store->requests());
    }

    public function testLogSearchCombinesSeverityMessageSanitizedContextAndRouteBeforePagination(): void
    {
        $app = $this->dashboard();
        $get = static fn(array $query) => $app->handle(new Request("GET", "/tools/inspect/logs",
            $query, serverParams: ["REMOTE_ADDR" => "127.0.0.1"]))->getContent();
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $profile = new RequestProfile(__DIR__, null);
        $context = ["job" => ["name" => "Import_1"], "token" => "private-token"];
        for ($i = 1; $i <= 21; $i++) {
            $profile->logs->warning("Retry #{$i}.", $context);
        }
        $profile->logs->info("Retry info", $context);
        $profile->logs->warning("Completed", $context);
        $profile->logs->warning("Retry other context", ["name" => "ImportX1"]);
        $store->record($profile, "POST", "/jobs/{id}", 200);
        $unmatched = new RequestProfile(__DIR__, null);
        $unmatched->logs->warning("Retry unmatched", $context);
        $store->record($unmatched, "GET", null, 404);

        $filters = ["range" => "1h", "level" => "warning", "message" => " RETRY ", "context" => "import_", "route" => "JOB"];
        $html = $get($filters);
        self::assertSame(20, substr_count($html, "<article>"));
        self::assertStringContainsString("POST /jobs/{id}", $html);
        self::assertStringContainsString("Retry #21.", $html);
        self::assertStringNotContainsString("Retry info", $html);
        self::assertStringNotContainsString("Completed", $html);
        self::assertStringNotContainsString("Retry other context", $html);
        self::assertStringNotContainsString("Retry unmatched", $html);
        $params = "&amp;level=warning&amp;message=RETRY&amp;context=import_&amp;route=JOB";
        self::assertStringContainsString("?range=1h{$params}&amp;page=2", $html);
        self::assertStringContainsString("?range=7d{$params}", $html);
        $older = $get($filters + ["page" => 2]);
        self::assertSame(1, substr_count($older, "<article>"));
        self::assertStringContainsString("Retry #1.", $older);
        self::assertStringContainsString("No matching log messages", $get(["context" => "private-token"]));
        self::assertStringContainsString("No matching log messages", $get(["message" => "%"]));
        self::assertStringContainsString("Retry unmatched", $get(["route" => "unmatched"]));
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;"', $get(["message" => '"><script>']));
    }

    public function testLogWindowUsesMessageTimeAndAccountsForOffsets(): void
    {
        $path = $this->directory . "/logs.sqlite";
        $store = new DiagnosticStore($path);
        $profile = new RequestProfile(__DIR__, null);
        $profile->logs->info("Older");
        $profile->logs->info("Newer");
        $store->record($profile, "GET", "/", 200);
        $db = new PDO("sqlite:" . $path);
        $db->exec("UPDATE logs SET logged_at = '2026-01-01T02:00:00.000+02:00' WHERE id = 1");
        $db->exec("UPDATE logs SET logged_at = '2026-01-01T01:00:01.000+01:00' WHERE id = 2");
        $start = (float) strtotime("2026-01-01T00:00:00Z");
        self::assertSame(["Older"], array_column($store->logsBetween($start, $start + 1, null, 20), "message"));
        self::assertSame(["Newer", "Older"], array_column($store->logsBetween($start, $start + 2, "info", 20), "message"));
    }

    public function testSlowQueryFiltersMatchLiteralTextAndInclusiveDurationBeforePagination(): void
    {
        $app = $this->dashboard();
        $get = static fn(array $query) => $app->handle(new Request("GET", "/tools/inspect/slow-queries",
            $query, serverParams: ["REMOTE_ADDR" => "127.0.0.1"]))->getContent();
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $queries = new QueryLog(__DIR__, 100, false);
        for ($i = 1; $i <= 21; $i++) {
            $queries->record("SELECT item_{$i} FROM articles", 150.25);
        }
        $queries->record("SELECT item_short", 150.24);
        $queries->record("SELECT itemX", 300);
        $queries->record("SELECT '100%'", 300);
        $store->record(new RequestProfile(__DIR__, $queries), "GET", "/articles/{id}", 200);
        $other = new QueryLog(__DIR__, 100, false);
        $other->record("SELECT item_other", 300);
        $store->record(new RequestProfile(__DIR__, $other), "GET", null, 404);

        $filters = ["range" => "1h", "sql" => "ITEM_", "route" => "Art", "min_ms" => "150.25"];
        $html = $get($filters);
        self::assertSame(20, substr_count($html, "<article>"));
        self::assertStringContainsString("SELECT item_21 FROM articles", $html);
        self::assertStringNotContainsString("item_short", $html);
        self::assertStringNotContainsString("item_other", $html);
        self::assertStringNotContainsString("itemX", $html);
        $params = "&amp;sql=ITEM_&amp;route=Art&amp;min_ms=150.25";
        self::assertStringContainsString("?range=1h{$params}&amp;page=2", $html);
        self::assertStringContainsString("?range=7d{$params}", $html);
        $older = $get($filters + ["page" => 2]);
        self::assertSame(1, substr_count($older, "<article>"));
        self::assertStringContainsString("SELECT item_1 FROM articles", $older);
        self::assertSame(1, substr_count($get(["sql" => "%"]), "<article>"));
        self::assertStringContainsString("item_other", $get(["route" => "unmatched"]));
        self::assertStringContainsString("No matching slow queries", $get(["min_ms" => "301"]));
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;"', $get(["sql" => '"><script>']));
        self::assertStringContainsString("item_other", $get(["min_ms" => "-5"]));
        self::assertStringContainsString("min_ms=0", $get(["min_ms" => "0"]));
    }

    public function testSlowQueriesHandleUnavailableHistoryWithoutExposingThePath(): void
    {
        $app = $this->dashboard(__DIR__);
        $response = $app->handle(new Request("GET", "/tools/inspect/slow-queries", serverParams: ["REMOTE_ADDR" => "::1"]));
        self::assertStringContainsString("History unavailable", $response->getContent());
        self::assertStringNotContainsString(__DIR__, $response->getContent());
    }

    public function testSlowQueriesShowEscapedStatementsWithSourceDurationAndRequest(): void
    {
        $app = $this->dashboard();
        $path = "/tools/inspect/slow-queries";
        $get = static fn(int $page) => $app->handle(new Request("GET", $path,
            ["range" => "7d", "page" => $page], serverParams: ["REMOTE_ADDR" => "::1"]));
        self::assertStringContainsString("No slow queries in the last 7d", $get(1)->getContent());
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $queries = new QueryLog(__DIR__, $store->slowQueryMs, false);
        $queries->record("SELECT fast", 99);
        for ($i = 1; $i <= 20; $i++) {
            $queries->record("SELECT item_{$i}", 100);
        }
        $line = __LINE__ + 1;
        $queries->record("SELECT '<script>' WHERE id = ?", 152.75);
        $store->record(new RequestProfile(__DIR__, $queries), "GET", "/items/{id}", 200);
        self::assertSame(403, $app->handle(new Request("GET", $path))->getStatus());
        $response = $get(1);
        self::assertSame(200, $response->getStatus());
        self::assertSame("private, no-store", $response->headers()->get("Cache-Control"));
        $html = $response->getContent();
        self::assertStringContainsString("&lt;script&gt;", $html);
        self::assertStringContainsString("WHERE id = ?", $html);
        self::assertStringContainsString("152.75 ms", $html);
        self::assertStringContainsString("DiagnosticsModuleTest.php:{$line}", $html);
        self::assertStringContainsString("GET /items/{id}", $html);
        self::assertStringContainsString('/tools/inspect?range=7d', $html);
        self::assertStringContainsString('?range=7d&amp;page=2', $html);
        self::assertSame(20, substr_count($html, "<article>"));
        $older = $get(2)->getContent();
        self::assertStringContainsString("SELECT item_1</code>", $older);
        self::assertStringNotContainsString("SELECT fast", $older);
        self::assertCount(1, $store->requests());
        self::assertSame([], $store->slowQueriesBetween(1, 2, 20));
    }

    public function testStorePaginationPreservesZeroFiltersAndOrdersTiedRequests(): void
    {
        $store = new DiagnosticStore(":memory:");
        $profile = new RequestProfile(__DIR__, null);
        $profile->logs->info("Item 0");
        $profile->logs->info("Other");
        $store->record($profile, "GET", "/items/0", 200);
        $store->record($profile, "POST", "/items/1", 201);
        $until = microtime(true) + 1;

        self::assertSame([2, 1], array_column($store->recentRequests(0, $until), "id"));
        self::assertSame([1], array_column($store->recentRequests(0, $until, route: "0"), "id"));
        self::assertSame([], $store->recentRequests(0, $until, status: 0));
        self::assertSame([], $store->logs(requestId: 0));
        self::assertSame([2], array_column($store->requests(limit: 0, offset: -1), "id"));
        $logs = $store->logsBetween(0, $until, null, 1, 1, message: "0");
        self::assertSame([1], array_column($logs, "request_id"));
        self::assertSame(["Item 0"], array_column($logs, "message"));
    }

    #[TestWith(["1h"])]
    #[TestWith(["24h"])]
    #[TestWith(["7d"])]
    public function testOverviewChartsFillEmptyBucketsAndUseCumulativeStatusShares(string $range): void
    {
        $path = $this->directory . "/charts.sqlite";
        $app = $this->dashboard($path);
        $store = $app->getInjector()->get(DiagnosticStore::class);
        foreach ([200, 404, 500] as $status) {
            $store->record(new RequestProfile(__DIR__, null), "GET", "/items", $status);
        }
        $seconds = ["1h" => 3600, "24h" => 86400, "7d" => 604800][$range];
        $db = new PDO("sqlite:" . $path);
        $db->prepare("UPDATE requests SET started_at = ? WHERE id = 1")->execute([time() - $seconds / 3]);

        $html = $app->handle(new Request("GET", "/tools/inspect", ["range" => $range],
            serverParams: ["REMOTE_ADDR" => "127.0.0.1"]))->getContent();
        self::assertSame(22, substr_count($html, "height: 0%"));
        self::assertSame(1, substr_count($html, "height: 50%"));
        self::assertSame(1, substr_count($html, "height: 100%"));
        self::assertStringContainsString("var(--diag-success) 0% 33.3333%, var(--diag-client) 33.3333% 66.6667%, var(--diag-server) 66.6667% 100%", $html);
        $tick = $range === "7d" ? "[A-Z][a-z]{2} [0-9]{1,2}" : "[0-9]{2}:[0-9]{2}";
        self::assertMatchesRegularExpression('~<div class="ticks">(?:\s*<span>' . $tick . '</span>){4}\s*<span>Now</span>~', $html);
    }

    public function testOverviewAggregatesAllRequestsInTheWindowAndLimitsOnlyTheTable(): void
    {
        $path = $this->directory . "/data.sqlite";
        $store = new DiagnosticStore($path);
        for ($i = 1; $i <= 13; $i++) {
            $store->record(new RequestProfile(__DIR__, null), "GET", "/item", $i === 3 ? 500 : 200);
        }
        (new PDO("sqlite:" . $path))->exec("UPDATE requests SET started_at = id, slow_count = 2, duration_ms = 3");
        $activity = $store->activity(2, 13, 2);
        self::assertSame([6, 5], array_column($activity, "total"));
        self::assertSame([1, 0], array_column($activity, "server"));
        self::assertSame([12, 10], array_column($activity, "slow"));
        self::assertSame([18.0, 15.0], array_column($activity, "duration"));
        self::assertSame(range(12, 3), array_column($store->recentRequests(2, 13), "id"));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function testViewDetailsAreCollectedOnlyForTheToolbar(bool $toolbar): void
    {
        $app = new Application();
        $app->initialize();
        $app->registerModule(Diagnostics::module(database: ":memory:"));
        if ($toolbar) {
            $app->registerModule(DevTools::module());
        }
        $views = null;
        Route::get("/views", static function () use (&$views): string {
            $views = Templates::observer();
            self::assertInstanceOf(ViewLog::class, $views);
            $views->cacheLookup("Item.atom.html", false);
            $views->templateRendered("Item.atom.html", 2.0);
            $views->cacheLookup("Item.atom.html", true);
            $views->templateRendered("Item.atom.html", 1.0);
            $views->componentRendered("Item", 4.0);
            return "OK";
        });

        $app->handle(new Request("GET", "/views"));
        $summary = $app->getInjector()->get(DiagnosticStore::class)->requests()[0];
        self::assertSame(2, $summary["template_count"]);
        self::assertSame(1, $summary["component_count"]);
        self::assertInstanceOf(ViewLog::class, $views);
        self::assertSame($toolbar ? 1 : 0, $views->hits);
        self::assertSame($toolbar ? 1 : 0, $views->misses);
        self::assertSame($toolbar ? ["Item.atom.html" => ["count" => 2, "ms" => 3.0, "hits" => 1, "misses" => 1]] : [], $views->templates);
        self::assertSame($toolbar ? ["Item" => ["count" => 1, "ms" => 4.0]] : [], $views->components);
    }

    public function testHistoryIsLazyPersistentAndUsesRoutePatterns(): void
    {
        $app = new Application();
        $app->initialize();
        self::assertFalse($app->getBindings()->has(DiagnosticStore::class));
        $app->getPaths()->alias("history", $this->directory);
        $app->registerModule(Diagnostics::module(database: "@history/requests.sqlite"));
        $path = $this->directory . "/requests.sqlite";
        self::assertFileDoesNotExist($path);
        Route::get("/items/{id}", static function (LoggerInterface $logger): Response {
            $logger->warning("Lookup", ["token" => "private-token", "nested" => ["password" => "private-password", "count" => 2]]);
            Log::info("Finished");
            return (new Response())->json(["ok" => true]);
        })->api();
        Route::get("/", static fn() => "<body>Hello</body>");
        $response = $app->handle(new Request("GET", "/items/private-id", ["param" => "private-query"]));
        self::assertSame('{"ok":true}', $response->getContent());
        self::assertFileExists($path);
        self::assertSame("<body>Hello</body>", $app->handle(new Request("GET", "/"))->getContent());

        $store = new DiagnosticStore($path);
        [$second, $first] = $store->requests();
        self::assertSame("/items/{id}", $first["route"]);
        self::assertSame(200, $first["status"]);
        self::assertSame(2, $first["log_count"]);
        self::assertSame(1, $first["warnings"]);
        self::assertSame(0, $first["query_count"]);
        self::assertGreaterThan(0, $first["peak_bytes"]);
        self::assertGreaterThanOrEqual(0, $first["duration_ms"]);
        self::assertSame([$first], $store->requests(limit: 1, offset: 1));
        self::assertSame($first, $store->request($first["id"]));
        self::assertSame([], $store->logs($second["id"]));
        $logs = $store->logs($first["id"]);
        self::assertSame(["Finished", "Lookup"], array_column($logs, "message"));
        self::assertSame("warning", $logs[1]["level"]);
        self::assertSame(["token" => "[redacted]", "nested" => ["password" => "[redacted]", "count" => 2]],
            json_decode($logs[1]["context"], true, flags: JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString("private-", json_encode([$store->requests(), $logs], JSON_THROW_ON_ERROR));
    }

    #[TestWith([403, 403])]
    #[TestWith([200, 500])]
    public function testGlobalMiddlewareFailureRecordsRenderedStatus(int $status, int $expected): void
    {
        $app = $this->dashboard();
        $app->getMiddlewares()->add(new class($status) implements MiddlewareInterface {
            public function __construct(private int $status) {}

            public function process(Request $request, RequestHandlerInterface $handler): Response
            {
                throw new HttpException($this->status, "Denied");
            }
        });
        $response = $app->handle(new Request("GET", "/private"));
        self::assertSame($expected, $response->getStatus());
        $store = $app->getInjector()->get(DiagnosticStore::class);
        self::assertSame($expected, $store->requests()[0]["status"]);
    }

    public function testEscapingFailureRestoresCollectorsAndPersistsTheFailedRequest(): void
    {
        $app = new Application();
        $app->initialize();
        $db = Connection::sqlite(":memory:");
        $previousListener = new QueryLog(__DIR__);
        $db->swapQueryListener($previousListener);
        $app->getBindings()->value(PdoConnection::class, $db);
        $app->registerModule(Diagnostics::module(database: ":memory:", slowQueryMs: 0));
        $injector = $app->getInjector();
        $capture = $injector->get(DiagnosticCapture::class);
        $middleware = new DiagnosticMiddleware($app, $capture);
        $error = new RuntimeException("private failure");
        $handler = new class($app, $error) implements RequestHandlerInterface {
            public function __construct(private Application $app, private RuntimeException $error) {}

            public function handle(Request $request): Response
            {
                $this->app->getInjector()->get(PdoConnection::class)->scalar("SELECT 1");
                Templates::observer()?->templateRendered("Failed.atom.html", 1.0);
                throw $this->error;
            }
        };

        $previousViews = new ViewLog(__DIR__);
        Templates::withObserver($previousViews, static function () use ($middleware, $handler, $error, $previousViews): void {
            try {
                $middleware->process(new Request("POST", "/failed"), $handler);
                self::fail("Expected the original handler exception.");
            } catch (RuntimeException $caught) {
                self::assertSame($error, $caught);
            }
            self::assertSame($previousViews, Templates::observer());
        });
        self::assertNull($capture->current);
        self::assertSame($previousListener, $db->swapQueryListener(null));
        self::assertSame(0, $previousViews->templateCount);

        $store = $injector->get(DiagnosticStore::class);
        self::assertCount(1, $store->requests());
        $failed = $store->requests()[0];
        self::assertSame("POST", $failed["method"]);
        self::assertSame(500, $failed["status"]);
        self::assertSame(1, $failed["template_count"]);
        self::assertSame(1, $failed["query_count"]);
        self::assertSame([RuntimeException::class], array_column($store->exceptions(), "type"));
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testToolbarAndStorageShareOneCaptureInEitherOrder(bool $toolbarFirst): void
    {
        $app = new Application();
        $app->initialize();
        $created = 0;
        $app->getBindings()->bind(PdoConnection::class)->toFactory(static function () use (&$created): Connection {
            $created++;
            return Connection::sqlite(":memory:");
        })->scoped();
        $modules = [DevTools::module(), Diagnostics::module(database: ":memory:", slowQueryMs: 0)];
        foreach ($toolbarFirst ? $modules : array_reverse($modules) as $module) {
            $app->registerModule($module);
        }
        $store = $app->getInjector()->get(DiagnosticStore::class);
        Route::get("/empty", static fn() => "OK");
        Route::get("/query", static function (PdoConnection $db): string {
            $db->scalar("SELECT :value", ["value" => "private-binding"]);
            Log::info("One message");
            return "<body>Hello</body>";
        });
        $app->handle(new Request("GET", "/empty"));
        self::assertSame(0, $created);
        for ($i = 1; $i <= 2; ++$i) {
            $html = $app->handle(new Request("GET", "/query"))->getContent();
            self::assertSame($i, $created);
            self::assertStringContainsString("Logs (1)", $html);
            self::assertStringContainsString("Queries (1)", $html);
            self::assertSame(1, substr_count($html, 'id="atom-devtools"'));
            self::assertNull($store->lastError);
            $request = $store->requests()[0];
            self::assertSame(1, $request["query_count"]);
            self::assertSame(1, $request["slow_count"]);
            self::assertSame(0, $request["template_count"]);
            self::assertCount(1, $store->logs($request["id"]));
            $queries = $store->slowQueries($request["id"]);
            self::assertCount(1, $queries);
            self::assertSame("SELECT :value", $queries[0]["sql"]);
            self::assertStringContainsString("DiagnosticsModuleTest.php:", $queries[0]["source"]);
        }
        self::assertCount(3, $store->requests());
        self::assertCount(2, $store->slowQueries());
    }

    public function testExceptionSearchCombinesLiteralTermsBeforePagination(): void
    {
        $app = $this->dashboard();
        $get = static fn(array $query) => $app->handle(new Request("GET", "/tools/inspect/exceptions",
            $query, serverParams: ["REMOTE_ADDR" => "127.0.0.1"]))->getContent();
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $profile = new RequestProfile(__DIR__, null);
        $profile->logs->exception(new RuntimeException(), "oldest");
        $store->record($profile, "GET", "/articles/{id}", 500);
        $batch = new RequestProfile(__DIR__, null);
        for ($i = 1; $i <= 20; $i++) {
            $batch->logs->exception(new RuntimeException(), "match-{$i}");
        }
        $store->record($batch, "POST", "/articles", 500);
        $other = new RequestProfile(__DIR__, null);
        $other->logs->exception(new \LogicException(), "wrong-type");
        $store->record($other, "GET", "/articles", 500);
        $store->record($profile, "GET", null, 404);

        $filters = ["range" => "1h", "type" => " runtime ", "file" => "MODULEtest", "route" => "ART"];
        $html = $get($filters);
        self::assertSame(20, substr_count($html, "<article>"));
        self::assertStringContainsString("match-20", $html);
        self::assertStringNotContainsString("wrong-type", $html);
        self::assertStringNotContainsString("oldest", $html);
        $params = "&amp;type=runtime&amp;file=MODULEtest&amp;route=ART";
        self::assertStringContainsString("?range=1h{$params}&amp;page=2", $html);
        self::assertStringContainsString("?range=7d{$params}", $html);
        $older = $get($filters + ["page" => 2]);
        self::assertSame(1, substr_count($older, "<article>"));
        self::assertStringContainsString("oldest", $older);
        self::assertStringContainsString("No matching exceptions", $get(["file" => "Other.php"]));
        self::assertStringContainsString("No matching exceptions", $get(["type" => "%"]));
        self::assertStringContainsString("No matching exceptions", $get(["route" => "_"]));
        self::assertStringContainsString("Unmatched", $get(["route" => "unmatched"]));
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;"', $get(["type" => '"><script>']));
    }

    public function testExceptionsPageLinksFailuresToTheirRequestWithoutExposingRawValues(): void
    {
        $app = $this->dashboard();
        $path = "/tools/inspect/exceptions";
        $get = static fn(int $page = 1) => $app->handle(new Request("GET", $path,
            ["range" => "1h", "page" => $page], serverParams: ["REMOTE_ADDR" => "127.0.0.1"]));
        self::assertStringContainsString("No exceptions in the last 1h", $get()->getContent());
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $profile = new RequestProfile(__DIR__, null);
        for ($i = 1; $i <= 20; $i++) {
            $profile->logs->warning("Handled", ["exception" => new RuntimeException("private-handled"), "error_id" => "<ref-{$i}>"]);
        }
        $store->record($profile, "POST", "/<items>", 200);
        $line = __LINE__ + 1;
        Route::get("/failed/{token}", static fn() => throw new RuntimeException("private-message"));
        $app->handle(new Request("GET", "/failed/private-url"));
        $failed = $store->requests()[0];
        $reference = $store->exceptions($failed["id"])[0]["error_id"];
        self::assertNotEmpty($reference);
        self::assertSame(403, $app->handle(new Request("GET", $path))->getStatus());
        $response = $get();
        self::assertSame("private, no-store", $response->headers()->get("Cache-Control"));
        $html = $response->getContent();
        self::assertSame(20, substr_count($html, "<article>"));
        self::assertStringContainsString("RuntimeException", $html);
        self::assertStringContainsString("DiagnosticsModuleTest.php:{$line}", $html);
        self::assertStringContainsString("GET /failed/{token}", $html);
        self::assertStringContainsString("Request #" . $failed["id"], $html);
        self::assertStringContainsString(">500</span>", $html);
        self::assertStringContainsString($reference, $html);
        self::assertStringNotContainsString("private-", $html);
        self::assertStringContainsString("POST /&lt;items&gt;", $html);
        self::assertStringContainsString("&lt;ref-20&gt;", $html);
        self::assertStringContainsString("?range=1h&amp;page=2", $html);
        $older = $get(2)->getContent();
        self::assertSame(1, substr_count($older, "<article>"));
        self::assertStringContainsString("&lt;ref-1&gt;", $older);
        self::assertStringNotContainsString($reference, $older);
        self::assertSame([], $store->exceptionsBetween(1, 2, 20));
        self::assertCount(2, $store->requests());
    }

    public function testExceptionsKeepTheirReferenceWithoutRawUrlsOrArguments(): void
    {
        $app = new Application();
        $app->initialize();
        $app->registerModule(Diagnostics::module(database: ":memory:"));
        Route::get("/failed/{token}", static fn() => throw new RuntimeException("private-message"));
        $response = $app->handle(new Request("GET", "/failed/private-url"));
        self::assertSame(500, $response->getStatus());
        $store = $app->getInjector()->get(DiagnosticStore::class);
        $request = $store->requests()[0];
        self::assertSame(500, $request["status"]);
        $exceptions = $store->exceptions($request["id"]);
        self::assertCount(1, $exceptions);
        self::assertSame(RuntimeException::class, $exceptions[0]["type"]);
        self::assertNotEmpty($exceptions[0]["error_id"]);
        self::assertStringContainsString($exceptions[0]["error_id"], $response->getContent());
        self::assertStringNotContainsString("private-", json_encode([$request, $store->logs(), $exceptions], JSON_THROW_ON_ERROR));
    }

    public function testSlowQueriesHaveAnIndependentBudgetAndRetentionCascades(): void
    {
        $path = $this->directory . "/history.sqlite";
        $store = new DiagnosticStore($path, slowQueryMs: 50, retentionDays: 1);
        $queries = new QueryLog(__DIR__, $store->slowQueryMs, false);
        $profile = new RequestProfile(__DIR__, $queries);
        for ($i = 0; $i < 110; $i++) {
            $queries->record("SELECT fast", 49);
        }
        $queries->record("SELECT slow", 50);
        $profile->logs->error("Failure", ["exception" => new RuntimeException()]);
        $store->record($profile, "GET", "/", 500);
        self::assertNull($store->lastError);
        self::assertSame(111, $store->requests()[0]["query_count"]);
        self::assertSame(["SELECT slow"], array_column($store->slowQueries(), "sql"));
        (new PDO("sqlite:" . $path))->exec("UPDATE requests SET started_at = 1");
        $store->record(new RequestProfile(__DIR__, null), "GET", "/next", 200);
        self::assertSame(["/next"], array_column($store->requests(), "route"));
        self::assertSame([], $store->logs());
        self::assertSame([], $store->exceptions());
        self::assertSame([], $store->slowQueries());
        $store->clear();
        self::assertSame([], $store->requests());
    }

    #[TestWith(["logs"])]
    #[TestWith(["slow_queries"])]
    #[TestWith(["exceptions"])]
    public function testFailedBatchRollsBackAndNextRequestCanWrite(string $table): void
    {
        $path = $this->directory . "/batch.sqlite";
        $store = new DiagnosticStore($path);
        self::assertSame([], $store->requests());
        $db = new PDO("sqlite:" . $path);
        $db->exec("CREATE TRIGGER reject_entry BEFORE INSERT ON {$table} BEGIN SELECT RAISE(ABORT, 'write failed'); END");
        $queries = new QueryLog(__DIR__, 100, false);
        $queries->record("SELECT 1", 123.5);
        $profile = new RequestProfile(__DIR__, $queries);
        $profile->logs->info("Log message");
        $profile->logs->exception(new RuntimeException());
        $store->record($profile, "GET", "/", 200);
        self::assertNotNull($store->lastError);
        self::assertSame([], $store->requests());
        self::assertSame([], $store->logs());
        self::assertSame([], $store->slowQueries());
        self::assertSame([], $store->exceptions());
        $db->exec("DROP TRIGGER reject_entry");
        $store->record($profile, "GET", "/", 200);
        self::assertNull($store->lastError);
        self::assertCount(1, $store->requests());
        $id = $store->requests()[0]["id"];
        self::assertSame($profile->logs->entries[0]["timestamp"], $store->logs($id)[0]["logged_at"]);
        self::assertSame(123.5, $store->slowQueries($id)[0]["duration_ms"]);
        self::assertNull($store->exceptions($id)[0]["error_id"]);
    }

    #[TestWith([1234, 0, "dedicated SQLite database"])]
    #[TestWith([0, 7, "dedicated SQLite database"])]
    #[TestWith([0x41544F4D, 0, "Unsupported diagnostics schema version"])]
    #[TestWith([0x41544F4D, 3, "Unsupported diagnostics schema version"])]
    public function testInitializationPreservesForeignAndUnsupportedFiles(int $owner, int $version, string $error): void
    {
        mkdir($this->directory);
        $path = $this->directory . "/existing.sqlite";
        $db = new PDO("sqlite:" . $path);
        $db->exec("PRAGMA application_id = {$owner}; PRAGMA user_version = {$version}");
        $store = new DiagnosticStore($path);
        $store->record(new RequestProfile(__DIR__, null), "GET", "/", 200);

        self::assertStringContainsString($error, (string) $store->lastError);
        self::assertSame($owner, $db->query("PRAGMA application_id")->fetchColumn());
        self::assertSame($version, $db->query("PRAGMA user_version")->fetchColumn());
        self::assertSame(0, $db->query("SELECT COUNT(*) FROM sqlite_master")->fetchColumn());

        // A failed initialization must not cache the rejected connection or retain its lock.
        $db->exec("PRAGMA application_id = 0; PRAGMA user_version = 0");
        self::assertSame([], $store->requests());
        self::assertSame(0x41544F4D, $db->query("PRAGMA application_id")->fetchColumn());
        self::assertSame(2, $db->query("PRAGMA user_version")->fetchColumn());
        self::assertSame("logs_time", $db->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name = 'logs_time'")->fetchColumn());
    }

    public function testVersionOneUpgradeIndexesExistingLogsAndPreservesHistory(): void
    {
        $path = $this->directory . "/upgrade.sqlite";
        $profile = new RequestProfile(__DIR__, null);
        $profile->logs->info("Before upgrade", ["item" => 42]);
        $store = new DiagnosticStore($path);
        $store->record($profile, "GET", "/items", 200);
        $requests = $store->requests();
        $logs = $store->logs();
        unset($store);

        $db = new PDO("sqlite:" . $path);
        $db->exec("DROP INDEX logs_time; PRAGMA user_version = 1");
        $upgraded = new DiagnosticStore($path);
        self::assertSame(1, $db->query("PRAGMA user_version")->fetchColumn());
        self::assertSame($logs, $upgraded->logs());
        self::assertSame($requests, $upgraded->requests());
        self::assertSame(2, $db->query("PRAGMA user_version")->fetchColumn());
        self::assertSame("logs_time", $db->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name = 'logs_time'")->fetchColumn());

        $next = new RequestProfile(__DIR__, null);
        $next->logs->info("After upgrade");
        $upgraded->record($next, "POST", "/items", 201);
        $rows = (new DiagnosticStore($path))->logsBetween(0, time() + 1, "info", 20);
        self::assertSame(["After upgrade", "Before upgrade"], array_column($rows, "message"));
    }

    public function testOpeningExistingHistoryDoesNotRequireAWriteLock(): void
    {
        $path = $this->directory . "/history.sqlite";
        $store = new DiagnosticStore($path);
        $store->record(new RequestProfile(__DIR__, null), "GET", "/first", 200);
        $writer = new PDO("sqlite:" . $path);
        $writer->exec("BEGIN IMMEDIATE");
        try {
            self::assertSame(["/first"], array_column((new DiagnosticStore($path))->requests(), "route"));
        } finally {
            $writer->rollBack();
        }
    }

    public function testUnrelatedDatabaseIsUntouchedAndStorageFailureKeepsTheResponse(): void
    {
        mkdir($this->directory);
        $path = $this->directory . "/existing.sqlite";
        $db = new PDO("sqlite:" . $path);
        $db->exec("CREATE TABLE requests (started_at INTEGER); INSERT INTO requests VALUES (1)");
        $app = new Application();
        $app->initialize();
        $app->registerModule(Diagnostics::module(database: $path));
        Route::get("/", static fn() => "Still works");
        $response = $app->handle(new Request("GET", "/"));
        self::assertSame(200, $response->getStatus());
        self::assertSame("Still works", $response->getContent());
        self::assertNotNull($app->getInjector()->get(DiagnosticStore::class)->lastError);
        self::assertSame(1, $db->query("SELECT COUNT(*) FROM requests")->fetchColumn());
        self::assertSame(0, $db->query("PRAGMA application_id")->fetchColumn());
    }
}
