<?php

declare(strict_types=1);

namespace Atom\Tests\Module;

use Atom\Application;
use Atom\Database\Connection;
use Atom\Database\DatabaseServices;
use Atom\Database\Driver\SqliteDriver;
use Atom\Di\Exception\ScopedDependencyException;
use Atom\Di\Provider;
use Atom\Di\ProviderLifetime;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\Request;
use Atom\Http\Response;
use Atom\Integration\View\ViewServices;
use Atom\Logging\Log;
use Atom\Modules\Accounts\Components\AccountsPanel;
use Atom\Modules\DevTools\DevTools;
use Atom\Modules\DevTools\LogBuffer;
use Atom\Modules\DevTools\QueryLog;
use Atom\Modules\Logging\Logging;
use Atom\Orm\Db;
use Atom\Orm\PdoConnection;
use Atom\Profiler\Profile;
use Atom\Router\Route;
use Atom\View\Render\ViewRenderer;
use Atom\View\Templates;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

final class DevToolsModuleTest extends TestCase
{
    private const string HTML = "<html><body>Hello</body></html>";

    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
    }

    public function testToolbarIsOptInAndUsesOnlyTheCurrentRequest(): void
    {
        $app = new Application();
        Route::get("/", static fn() => self::HTML);
        Route::get("/items/{id}", static function (): Response {
            Profile::measure("demo.<work>", static fn() => 42, ["token" => "private-metadata"]);
            return (new Response())->header("Content-Type", "text/html; charset=UTF-8")
                ->header("Content-Length", 100)->header("ETag", "original")
                ->content('<html><body><section atom:update-root>Item</section></body></html>');
        })->name("items.show");
        $app->initialize();
        self::assertSame(self::HTML, $app->handle(new Request("GET", "/"))->getContent());

        $app->registerModule(DevTools::module());
        $app->registerModule(DevTools::module());
        $response = $app->handle(new Request("GET", "/items/private-id", ["token" => "private-query"]));
        $html = $response->getContent();
        self::assertSame(1, substr_count($html, 'id="atom-devtools"'));
        self::assertStringContainsString("<section atom:update-root><style>", $html);
        foreach (["GET /items/{id}", "items.show", "200 OK", "demo.&lt;work&gt;", "MiB", "Peak", "ms"] as $value) {
            self::assertStringContainsString($value, $html);
        }
        self::assertStringNotContainsString("private-", $html);
        self::assertFalse($response->headers()->has("Content-Length"));
        self::assertFalse($response->headers()->has("ETag"));
        self::assertSame("private, no-store", $response->headers()->get("Cache-Control"));

        $next = $app->handle(new Request("GET", "/"))->getContent();
        self::assertStringContainsString('id="atom-devtools"', $next);
        self::assertStringNotContainsString("demo.", $next);
        self::assertStringNotContainsString("Database queries", $next);
        self::assertStringEndsWith("</body></html>", $next);
    }

    #[TestWith(['<html><head><script>const example = "<section atom:update-root>";</script></head><body>Page', '</body></html>'])]
    #[TestWith(['<html><body><!-- <main atom:update-root> --><section title="a > b" atom:update-root>', 'Page</section></body></html>'])]
    #[TestWith(['<body><div title="a atom:update-root b" data-atom:update-root>Page</div>', '</body>'])]
    #[TestWith(['<body><textarea><main atom:update-root></textarea><template><div atom:update-root></div></template>', '</body>'])]
    #[TestWith(['<body><script>const id = \'id="atom-devtools"\';</script>Page', '</body><!-- </body> -->'])]
    #[TestWith(['<BODY><STYLE>p::after { content: "<section atom:update-root>"; }</STYLE><MAIN ATOM:UPDATE-ROOT="">', 'Page</MAIN></BODY>'])]
    #[TestWith(['<body><input atom:update-root><main atom:update-root>', 'Page</main></body>'])]
    public function testToolbarIsInsertedOnlyAtRealHtmlBoundaries(string $before, string $after): void
    {
        $app = new Application();
        Route::get("/", static fn() => $before . $after);
        $app->initialize();
        $app->registerModule(DevTools::module());
        $html = $app->handle(new Request("GET", "/"))->getContent();
        self::assertStringStartsWith($before . "<style>", $html);
        self::assertStringEndsWith($after, $html);
    }

    public function testViewsAggregateRepeatedRendersAndExcludeToolbarWork(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(ViewServices::class);
            }
        };
        Route::get("/views", static function (): string {
            $renderer = new ViewRenderer();
            return "<html><body>" . $renderer->renderComponent(AccountsPanel::class, ["title" => "First"])
                . $renderer->renderComponent(AccountsPanel::class, ["title" => "Second"]) . "</body></html>";
        });
        Route::get("/", static fn() => self::HTML);
        $app->initialize();
        $app->registerModule(DevTools::module());
        $html = $app->handle(new Request("GET", "/views"))->getContent();
        self::assertStringContainsString("Cache · 1 hit · 1 miss", $html);
        self::assertStringContainsString("Templates (2)", $html);
        self::assertStringContainsString("Components (2)", $html);
        self::assertSame(1, substr_count($html, "AccountsPanel.atom.html"));
        self::assertSame(1, substr_count($html, AccountsPanel::class));
        self::assertSame(2, preg_match_all('/<span>2<\/span>\s*<strong>\d+\.\d{2} ms<\/strong>/', $html));
        self::assertStringNotContainsString("Toolbar.atom.html", $html);
        self::assertNull(Templates::observer());
        $warm = $app->handle(new Request("GET", "/views"))->getContent();
        self::assertStringContainsString("Cache · 2 hits · 0 misses", $warm);
        $next = $app->handle(new Request("GET", "/"))->getContent();
        self::assertStringContainsString("No templates or components rendered", $next);
    }

    public function testLogsAreRequestScopedWithoutAConfiguredLogger(): void
    {
        $app = new Application();
        Route::get("/logs", static function (LoggerInterface $logger): string {
            $logger->debug("Read <script>", ["tags" => ["special" => "<img>", "api_key" => "hidden-value"]]);
            Log::info("Started");
            $logger->warning("Warning message", ["header" => "Bearer hidden-token"]);
            Log::error("Failed", ["exception" => new \RuntimeException("hidden-error")]);
            return self::HTML;
        });
        Route::get("/", static fn() => self::HTML);
        $app->initialize();
        $app->registerModule(DevTools::module());
        $html = $app->handle(new Request("GET", "/logs"))->getContent();
        self::assertStringContainsString("Logs (4)", $html);
        self::assertMatchesRegularExpression('/<time>\d\d:\d\d:\d\d\.\d{3}<\/time>/', $html);
        self::assertStringContainsString('data-severity="warning">warning', $html);
        self::assertStringContainsString("Read &lt;script&gt;", $html);
        self::assertStringContainsString("&lt;img&gt;", $html);
        self::assertStringContainsString("[redacted]", $html);
        self::assertStringNotContainsString("hidden-", $html);
        self::assertStringContainsString("No messages logged", $app->handle(new Request("GET", "/"))->getContent());
    }

    public function testLogsAreForwardedOnceWithOriginalContext(): void
    {
        $file = tempnam(sys_get_temp_dir(), "atom-logs-");
        self::assertNotFalse($file);
        try {
            $app = new Application();
            Route::get("/", static function (LoggerInterface $logger): string {
                $logger->notice("Saved", ["token" => "original-token"]);
                Log::info("Done");
                return self::HTML;
            });
            $app->initialize();
            $app->registerModule(DevTools::module());
            $app->registerModule(Logging::file($file));
            $html = $app->handle(new Request("GET", "/"))->getContent();
            self::assertStringContainsString("Logs (2)", $html);
            self::assertStringNotContainsString("original-token", $html);
            $written = (string) file_get_contents($file);
            self::assertStringContainsString("original-token", $written);
            self::assertSame(1, substr_count($written, "NOTICE: Saved"));
            self::assertSame(1, substr_count($written, "INFO: Done"));
        } finally {
            unlink($file);
        }
    }

    #[TestWith([LoggerInterface::class, ProviderLifetime::Singleton])]
    #[TestWith([PdoConnection::class, ProviderLifetime::Scoped])]
    #[TestWith([PdoConnection::class, ProviderLifetime::Singleton])]
    public function testUnusedServicesAreNeverResolved(string $token, ProviderLifetime $lifetime): void
    {
        $app = new Application();
        $app->initialize();
        $calls = 0;
        $app->getBindings()->setProvider(Provider::factory($token, static function () use (&$calls): never {
            ++$calls;
            throw new \RuntimeException("Unavailable");
        }, $lifetime));
        $app->registerModule(DevTools::module());
        Route::get("/", static fn() => self::HTML);

        $response = $app->handle(new Request("GET", "/"));
        self::assertSame(0, $calls);
        self::assertSame(200, $response->getStatus());
        self::assertStringContainsString('id="atom-devtools"', $response->getContent());
    }

    public function testSingletonCanKeepItsLoggerAcrossRequests(): void
    {
        $app = new Application();
        $app->initialize();
        $bindings = $app->getBindings();
        $bindings->bind(LoggerInterface::class)->to(RecordingLogger::class)->singleton();
        $bindings->bind(LoggingWorker::class)->toSelf()->singleton();
        $original = $app->getInjector()->get(LoggerInterface::class);
        $app->registerModule(DevTools::module());
        $request = 0;
        Route::get("/", static function (LoggingWorker $worker, LoggerInterface $logger) use (&$request): string {
            $worker->logger->info("worker-" . ++$request);
            $logger->notice("route-" . $request);
            Log::info("facade-" . $request);
            return self::HTML;
        });
        foreach ([1, 2] as $index) {
            $response = $app->handle(new Request("GET", "/"));
            self::assertSame(200, $response->getStatus());
            self::assertStringContainsString("Logs (3)", $response->getContent());
            self::assertStringContainsString("worker-" . $index, $response->getContent());
        }
        self::assertStringNotContainsString("worker-1", $response->getContent());
        self::assertInstanceOf(RecordingLogger::class, $original);
        self::assertSame(["worker-1", "route-1", "facade-1", "worker-2", "route-2", "facade-2"], $original->messages);
    }

    #[TestWith([ProviderLifetime::Scoped])]
    #[TestWith([ProviderLifetime::Transient])]
    public function testLoggerLifetimeIsPreserved(ProviderLifetime $lifetime): void
    {
        $app = new Application();
        $app->initialize();
        $instances = [];
        $app->getBindings()->setProvider(Provider::factory(
            LoggerInterface::class,
            static function () use (&$instances): RecordingLogger {
                return $instances[] = new RecordingLogger();
            },
            $lifetime
        ));
        $app->registerModule(DevTools::module());
        Route::get("/", static function (LoggerInterface $first, LoggerInterface $second): string {
            $first->info("one");
            $second->info("two");
            Log::info("three");
            return self::HTML;
        });
        for ($i = 0; $i < 2; $i++) {
            $html = $app->handle(new Request("GET", "/"))->getContent();
            self::assertStringContainsString("Logs (3)", $html);
        }
        $messages = array_values(array_filter(array_map(static fn(RecordingLogger $logger) => $logger->messages, $instances)));
        $expected = $lifetime === ProviderLifetime::Scoped ? [["one", "two", "three"]] : [["one"], ["two"], ["three"]];
        self::assertSame([...$expected, ...$expected], $messages);
    }

    public function testDevToolsStillRejectsScopedLoggerInSingleton(): void
    {
        $app = new Application();
        $app->initialize();
        $app->getBindings()->bind(LoggerInterface::class)->to(RecordingLogger::class)->scoped();
        $app->getBindings()->bind(LoggingWorker::class)->toSelf()->singleton();
        $app->registerModule(DevTools::module());
        Route::get("/", static fn() => self::HTML);
        self::assertSame(200, $app->handle(new Request("GET", "/"))->getStatus());

        $this->expectException(ScopedDependencyException::class);
        $app->getInjector()->get(LoggingWorker::class);
    }

    public function testLogLimitKeepsCountingSevereMessages(): void
    {
        $logs = new LogBuffer();
        for ($i = 0; $i < 100; $i++) {
            $logs->info("Message");
        }
        $logs->warning("Warning");
        $logs->critical("Critical");
        self::assertSame(102, $logs->count);
        self::assertCount(100, $logs->entries);
        self::assertSame(1, $logs->warnings);
        self::assertSame(1, $logs->errors);
    }

    public function testTimelineOrdersNestedSpansAndKeepsRepeatedCallsSeparate(): void
    {
        $app = new Application();
        Route::get("/", static function (): string {
            $outer = Profile::begin("outer");
            Profile::measure("repeated", static fn() => usleep(1000));
            Profile::measure("repeated", static fn() => usleep(1000));
            $outer->end();
            Profile::measure("after", static fn() => 1);
            return self::HTML;
        });
        $app->initialize();
        $app->registerModule(DevTools::module());
        $html = $app->handle(new Request("GET", "/"))->getContent();
        preg_match_all(
            '/class="atom-dev-row" style="--depth:(\d+);--start:([\d.]+)%;--duration:([\d.]+)%">\s*<span>([^<]+)<\/span>/',
            $html,
            $rows
        );
        self::assertSame(["outer", "repeated", "repeated", "after"], $rows[4]);
        self::assertSame(["0", "1", "1", "0"], $rows[1]);
        self::assertGreaterThan((float) $rows[2][1], (float) $rows[2][2]);
        self::assertGreaterThan((float) $rows[3][1], (float) $rows[3][0]);
        foreach ($rows[2] as $index => $start) {
            self::assertLessThanOrEqual(100.0001, (float) $start + (float) $rows[3][$index]);
        }
        self::assertStringContainsString("×2", $html);
        self::assertStringNotContainsString("request.dispatch", $html);
    }

    public function testQueryWarningsUseTheFirstExecutionAndCountBeyondTheDisplayLimit(): void
    {
        $log = new QueryLog(str_replace("\\", "/", dirname(__DIR__)));
        $log->record("SELECT 'a b'", 99.99);
        self::assertSame("Module/DevToolsModuleTest.php:" . (__LINE__ - 1), $log->entries[0]["source"]["label"]);
        $log->record("SELECT 'a  b'", 0);
        $log->record("  SELECT 'a b'  ", 100);
        self::assertFalse($log->entries[0]["slow"]);
        self::assertNull($log->entries[1]["duplicateOf"]);
        self::assertTrue($log->entries[2]["slow"]);
        self::assertSame(1, $log->entries[2]["duplicateOf"]);
        for ($i = 4; $i <= 100; $i++) {
            $log->record("SELECT " . $i, 1);
        }
        $log->record("SELECT 'a b'", 200);
        $log->record("SELECT :id", 1);
        $log->record("SELECT :id", 1);
        self::assertCount(100, $log->entries);
        self::assertSame(103, $log->count);
        self::assertSame(3, $log->duplicates);
        self::assertSame(2, $log->slow);
    }

    public function testSingletonFactoriesRunOnlyOnFirstUseAndListenersAreRestored(): void
    {
        $app = new Application();
        $app->initialize();
        $created = [];
        $original = new QueryLog(__DIR__);
        $bindings = $app->getBindings();
        $bindings->bind(PdoConnection::class)->toFactory(static function () use (&$created, $original): Connection {
            $created[] = "database";
            $connection = Connection::sqlite(":memory:");
            $connection->swapQueryListener($original);
            return $connection;
        })->singleton();
        $bindings->bind(LoggerInterface::class)->toFactory(static function () use (&$created): RecordingLogger {
            $created[] = "logger";
            return new RecordingLogger();
        })->singleton();
        $app->registerModule(DevTools::module());
        Route::get("/", static fn() => self::HTML);
        Route::get("/use", static function (PdoConnection $connection): string {
            $connection->scalar("SELECT 42");
            Connection::sqlite(":memory:")->scalar("SELECT 99");
            Log::info("ready");
            return self::HTML;
        });
        $app->handle(new Request("GET", "/"));
        self::assertSame([], $created);
        foreach ([1, 2] as $request) {
            $html = $app->handle(new Request("GET", "/use"))->getContent();
            self::assertSame(["database", "logger"], $created);
            self::assertStringContainsString("Queries (1)", $html);
            self::assertStringContainsString("SELECT 42", $html);
            self::assertStringNotContainsString("SELECT 99", $html);
            self::assertStringContainsString("Logs (1)", $html);
            $app->getInjector()->get(PdoConnection::class)->scalar("SELECT 1");
            self::assertSame($request, $original->count);
        }
    }

    public function testQueryListenerSharesTheRoutesScopedConnection(): void
    {
        $app = new Application();
        $app->initialize();
        $created = 0;
        $app->getBindings()->bind(PdoConnection::class)
            ->toFactory(static function () use (&$created): Connection {
                $created++;
                return Connection::sqlite(":memory:");
            })->scoped();
        $app->registerModule(DevTools::module());
        Route::get("/first", static function (PdoConnection $connection): string {
            $connection->execute("CREATE TABLE articles (id INTEGER)");
            return self::HTML;
        });
        Route::get("/second", static function (PdoConnection $connection): string {
            $connection->scalar("SELECT 42");
            return self::HTML;
        });

        $first = $app->handle(new Request("GET", "/first"))->getContent();
        self::assertSame(1, $created);
        self::assertStringContainsString("Queries (1)", $first);
        self::assertStringContainsString("CREATE TABLE articles", $first);

        $second = $app->handle(new Request("GET", "/second"))->getContent();
        self::assertSame(2, $created);
        self::assertStringContainsString("Queries (1)", $second);
        self::assertStringContainsString("SELECT 42", $second);
        self::assertStringNotContainsString("CREATE TABLE articles", $second);
    }

    public function testDatabaseQueriesAreEscapedTimedAndScopedToOneRequest(): void
    {
        $app = new class extends Application {
            protected function services(ServiceProviderRegistry $providers): void
            {
                $providers->add(new DatabaseServices(SqliteDriver::memory()));
            }
        };
        Route::get("/", static fn() => self::HTML);
        $firstLine = __LINE__ + 2;
        Route::get("/queries", static function (Connection $connection, Db $db): string {
            $db->execute("CREATE TABLE users (name TEXT)");
            $connection->execute("INSERT INTO users VALUES (:name)", ["name" => "private-value"]);
            $connection->execute("INSERT INTO users VALUES (:name)", ["name" => "private-second"]);
            $connection->all("SELECT * FROM users /* <script> */");
            return self::HTML;
        });
        $app->initialize();
        $app->registerModule(DevTools::module());
        $html = $app->handle(new Request("GET", "/queries"))->getContent();
        self::assertMatchesRegularExpression('/Queries \(4\).*?\d+\.\d{2} ms/', $html);
        self::assertSame(4, substr_count($html, 'class="atom-dev-query"'));
        preg_match_all('/class="atom-dev-query-source" data-file="([^"]+)" data-line="(\d+)">([^<]+)</', $html, $sources);
        self::assertSame(array_fill(0, 4, str_replace("\\", "/", __FILE__)), $sources[1]);
        self::assertSame(range($firstLine, $firstLine + 3), array_map("intval", $sources[2]));
        self::assertSame(array_map(
            static fn(int $line): string => basename(__FILE__) . ":" . $line,
            range($firstLine, $firstLine + 3)
        ), $sources[3]);
        self::assertStringContainsString("1 duplicate", $html);
        self::assertStringContainsString("Duplicate of #2", $html);
        self::assertStringContainsString('class="atom-dev-alert"', $html);
        self::assertStringNotContainsString("private-second", $html);
        self::assertStringContainsString("CREATE TABLE users", $html);
        self::assertStringContainsString("INSERT INTO users VALUES (:name)", $html);
        self::assertStringContainsString("SELECT * FROM users /* &lt;script&gt; */", $html);
        self::assertStringNotContainsString("private-value", $html);
        $next = $app->handle(new Request("GET", "/"))->getContent();
        self::assertStringContainsString("No queries executed.", $next);
        self::assertStringNotContainsString('class="atom-dev-alert"', $next);
        self::assertStringNotContainsString("CREATE TABLE", $next);
    }

    #[TestWith(["Content-Type", "application/json"])]
    #[TestWith(["Content-Type", "text/plain"])]
    #[TestWith(["Content-Disposition", "attachment"])]
    #[TestWith(["Content-Encoding", "gzip"])]
    #[TestWith(["Location", "/next"])]
    #[TestWith(["Content-Type", "text/html", "<p>Fragment</p>"])]
    #[TestWith(["Content-Type", "text/html", '<script>const doc = "<body>Page</body>";</script>'])]
    #[TestWith(["Content-Type", "text/html", '<body>Page<script>const end = "</body>";</script>'])]
    #[TestWith(["Content-Type", "text/html", "<body><details id='atom-devtools'></details></body>"])]
    #[TestWith(["Content-Type", "text/html", '<body><main atom:update-root><div id=atom-devtools></div></main></body>'])]
    #[TestWith(["Content-Type", "text/html", '<body><div title="unfinished></body>'])]
    public function testLeavesOtherResponsesIntact(string $header, string $value, string $body = self::HTML): void
    {
        $app = new Application();
        Route::get("/", static fn() => (new Response())->header($header, $value)->content($body));
        $app->initialize();
        $app->registerModule(DevTools::module());
        self::assertSame($body, $app->handle(new Request("GET", "/"))->getContent());
    }

    public function testSkipsApiRoutesAndDoesNotConsumeStreams(): void
    {
        $app = new Application();
        $called = false;
        $stream = (new Response())->stream(static function () use (&$called): void {
            $called = true;
        });
        Route::get("/stream", static fn() => $stream);
        Route::get("/api", static fn() => (new Response())->content(self::HTML))->api();
        $app->initialize();
        $app->registerModule(DevTools::module());
        self::assertSame(self::HTML, $app->handle(new Request("GET", "/api"))->getContent());
        self::assertSame($stream, $app->handle(new Request("GET", "/stream")));
        self::assertFalse($called);
    }
}

final readonly class LoggingWorker
{
    public function __construct(public LoggerInterface $logger) {}
}

final class RecordingLogger extends AbstractLogger
{
    /** @var list<string> */
    public array $messages = [];

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->messages[] = (string) $message;
    }
}
