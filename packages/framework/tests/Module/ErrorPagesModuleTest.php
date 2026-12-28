<?php

declare(strict_types=1);

namespace Atom\Tests\Module;

use Atom\Application;
use Atom\Di\Exception\DependencyResolutionException;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Di\ServiceProviderRegistry;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Http\HttpException;
use Atom\Http\Request;
use Atom\Http\RequestIdMiddleware;
use Atom\Http\RequestIdOptions;
use Atom\Http\Response;
use Atom\Module\ModuleContext;
use Atom\Module\ModuleInterface;
use Atom\Module\ModuleRegistry;
use Atom\Modules\ErrorPages\DefaultErrorPageHandler;
use Atom\Modules\ErrorPages\ErrorPages;
use Atom\Modules\ErrorPages\ErrorPagesOptions;
use Atom\Modules\ErrorPages\StatusPage;
use Atom\Page\PageServices;
use Atom\Router\MatchedRoute;
use Atom\Router\Route;
use Atom\Router\RouteEntry;
use Atom\Support\Paths;
use Atom\Tests\Module\Fixtures\Errors\FallbackPage;
use Atom\Tests\Module\Fixtures\Errors\MissingPage;
use Atom\View\Component\ComponentInterface;
use Atom\View\Component\ComponentRegistry;
use Atom\View\Parser\ViewParser;
use Atom\View\Parser\ViewParseException;
use Atom\View\Render\ViewRenderException;
use Atom\View\Render\ViewRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Throwable;

final class ErrorPagesModuleTest extends TestCase
{
    protected function tearDown(): void
    {
        Application::$app = null;
        Route::clearRouter();
        putenv("APP_DEBUG");
        unset($_ENV["APP_DEBUG"], $_SERVER["APP_DEBUG"]);
    }

    public function testDefaultNotFoundPageIsStandaloneAndProductionSafe(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions());

        $response = $handler->forStatus(404, new Request("GET", "/missing"));

        $this->assertSame(404, $response->getStatus());
        $this->assertSame("text/html; charset=utf-8", $response->headers()->get("Content-Type"));
        $this->assertSame("no-store", $response->headers()->get("Cache-Control"));
        $this->assertStringContainsString("<!doctype html>", $response->getContent());
        $stylesheet = file_get_contents(__DIR__ . "/../../src/Modules/ErrorPages/Resources/error.css");
        $this->assertIsString($stylesheet);
        $this->assertStringContainsString("<style>" . $stylesheet . "</style>", $response->getContent());
        $this->assertStringContainsString("HTTP 404", $response->getContent());
        $this->assertStringContainsString("Page not found", $response->getContent());
        $this->assertStringNotContainsString("Reference:", $response->getContent());
        $this->assertStringNotContainsString("Suggested fix", $response->getContent());
        $this->assertStringNotContainsString("routes:list", $response->getContent());
        $this->assertStringNotContainsString("Diagnostics", $response->getContent());
        $this->assertStringNotContainsString("<script", $response->getContent());
        $this->assertStringNotContainsString("<link", $response->getContent());
    }

    public function testCustomPagesShareALayoutAndPreserveHttpSemantics(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(
            pages: [404 => MissingPage::class],
            defaultPage: FallbackPage::class
        ));
        $request = new Request("GET", "/missing");
        $missing = $handler->forStatus(404, $request);
        self::assertSame(404, $missing->getStatus());
        self::assertStringContainsString("<main>404: Custom missing page", $missing->getContent());
        $response = $handler->forStatus(405, $request, ["Allow" => "POST"]);
        self::assertSame(405, $response->getStatus());
        self::assertSame("POST", $response->headers()->get("Allow"));
        self::assertStringContainsString("<main>405: Method not allowed", $response->getContent());
    }

    public function testDebugAndJsonBypassCustomPages(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(defaultPage: FallbackPage::class));
        $json = new Request("GET", "/missing", headers: ["Accept" => "application/json"]);
        self::assertJson($handler->forStatus(404, $json)->getContent());
        $debug = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true, defaultPage: FallbackPage::class));
        $response = $debug->forStatus(404, new Request("GET", "/missing"));
        self::assertStringContainsString("Diagnostics", $response->getContent());
    }

    public function testBrokenPagesFallBackWithoutExposingTheOriginalException(): void
    {
        $broken = new class(500, "", "", null) extends StatusPage {
            public function template(): string
            {
                throw new RuntimeException("broken template");
            }
        };
        $request = new Request("GET", "/");
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(
            pages: [500 => $broken::class],
            defaultPage: FallbackPage::class
        ));
        $error = $handler->forException(new RuntimeException("private"), $request);
        self::assertSame(500, $error->getStatus());
        self::assertStringContainsString("<main>500: Something went wrong", $error->getContent());
        self::assertStringNotContainsString("private", $error->getContent());
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(defaultPage: $broken::class));
        self::assertStringContainsString("<!doctype html>", $handler->forStatus(500, $request)->getContent());
    }

    public function testDebugStatusPageIncludesRequestDiagnosticsAndAllowedMethods(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));

        $response = $handler->forStatus(405, new Request("DELETE", "/articles"), ["ALLOW" => "GET, POST"]);

        $this->assertSame(405, $response->getStatus());
        $this->assertSame("GET, POST", $response->headers()->get("Allow"));
        $this->assertStringContainsString("Use one of the allowed methods (GET, POST)", $response->getContent());
        $this->assertStringContainsString("Diagnostics", $response->getContent());
        $this->assertStringContainsString("DELETE", $response->getContent());
        $this->assertStringContainsString("/articles", $response->getContent());
        $this->assertStringContainsString("GET, POST", $response->getContent());
        $this->assertStringNotContainsString("<summary>Stack trace</summary>", $response->getContent());
    }

    public function testDebugPageShowsOneEscapedSuggestionBeforeDiagnostics(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $html = $handler->forStatus(405, new Request("POST", "/items"), ["Allow" => "<custom>"])->getContent();

        $this->assertStringContainsString("<h2>Suggested fix</h2>", $html);
        $this->assertStringContainsString("allowed methods (&lt;custom&gt;)", $html);
        $this->assertStringNotContainsString("<custom>", $html);
        $this->assertStringNotContainsString("<dt>Suggestion</dt>", $html);
        $this->assertMatchesRegularExpression('/Suggested fix.*Diagnostics/s', $html);
    }

    public function testCopyDetailsIncludesOnlyShareableMetadata(): void
    {
        $context = new InjectionContext();
        $entry = RouteEntry::post("/items/{id}", [ErrorContextController::class, "reset"])
            ->name("items.update")->middleware(RequestIdMiddleware::class);
        $context->set(MatchedRoute::class, new MatchedRoute($entry, ["id" => "private-id"]));
        $request = new Request("POST", "/items/private-id?key=private-key", ["page" => "private-query"],
            ["name" => "private-body"], headers: ["Cookie" => "private-cookie"]);
        $root = new \LogicException("private-root");
        $exception = new HttpException(503, "private-message", previous: $root);
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true), context: $context);
        $html = $handler->forException($exception, $request)->getContent();

        self::assertStringContainsString("Copy error details", $html);
        self::assertSame(1, substr_count($html, 'class="atom-dev-editor"'));
        self::assertStringContainsString('data-line="' . $root->getLine() . '"', $html);
        self::assertSame(1, preg_match('/<textarea[^>]*>(.*?)<\/textarea>/s', $html, $match));
        $details = html_entity_decode($match[1]);
        self::assertStringContainsString("HTTP 503", $details);
        self::assertStringContainsString("Reference: err_", $details);
        self::assertStringContainsString("POST /items/{id}", $details);
        self::assertStringContainsString("items.update", $details);
        self::assertStringContainsString(ErrorContextController::class . "::reset", $details);
        self::assertStringContainsString(RequestIdMiddleware::class, $details);
        self::assertStringContainsString("Root cause: LogicException at ErrorPagesModuleTest.php:" . $root->getLine(), $details);
        self::assertStringContainsString("Exception: " . HttpException::class, $details);
        self::assertStringNotContainsString("private-", $details);
        self::assertStringNotContainsString(__DIR__, $details);
        self::assertStringNotContainsString('$exception', $details);

        $missing = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $html = $missing->forStatus(404, $request)->getContent();
        self::assertSame(1, preg_match('/<textarea[^>]*>(.*?)<\/textarea>/s', $html, $match));
        self::assertStringContainsString("[no matched route]", $match[1]);
        self::assertStringNotContainsString("private-", $match[1]);
        $production = new DefaultErrorPageHandler(new ErrorPagesOptions());
        self::assertStringNotContainsString("Copy error details", $production->forException($exception, $request)->getContent());
    }

    public function testDebugRequestContextShowsMatchedRouteAndRedactsInputs(): void
    {
        $_ENV["APP_DEBUG"] = "true";
        $app = new ErrorTestApplication();
        $app->initialize();
        $app->getMiddlewares()->add(new RequestIdMiddleware(new RequestIdOptions()));
        Route::post("/reset/{token}", [ErrorContextController::class, "reset"])
            ->name("account.reset")
            ->middleware(RequestIdMiddleware::class);

        $secret = bin2hex(random_bytes(5));
        $request = new Request("POST", "/reset/$secret", ["page" => 3, "api_key" => $secret],
            body: json_encode(["title" => "<demo>", "user" => ["newPassword" => $secret, "name" => "Sam"]], JSON_THROW_ON_ERROR),
            headers: ["Content-Type" => "application/json", "Authorization" => "Bearer $secret"]
        );
        $json = $app->handle($request->withHeader("Accept", "application/json"))->getContent();
        $debug = json_decode($json, true, flags: JSON_THROW_ON_ERROR)["error"]["debug"];
        $context = $debug["request"];
        self::assertSame("/reset/{token}", $context["route"]);
        self::assertSame("account.reset", $context["name"]);
        self::assertSame(ErrorContextController::class . "::reset", $context["controller"]);
        self::assertContains(RequestIdMiddleware::class, $context["middleware"]["global"]);
        self::assertSame([RequestIdMiddleware::class], $context["middleware"]["route"]);
        self::assertSame(["token" => "[redacted]"], $context["parameters"]["route"]);
        self::assertSame(["page" => 3, "api_key" => "[redacted]"], $context["parameters"]["query"]);
        self::assertSame(["newPassword" => "[redacted]", "name" => "Sam"], $context["parameters"]["body"]["user"]);
        self::assertStringNotContainsString($secret, $json);

        $html = $app->handle($request)->getContent();
        self::assertStringContainsString("<summary>Request context</summary>", $html);
        self::assertStringContainsString("account.reset", $html);
        self::assertStringContainsString("ErrorContextController::reset", $html);
        self::assertStringContainsString("Route middleware", $html);
        self::assertStringContainsString("&lt;demo&gt;", $html);
        self::assertStringContainsString("[redacted]", $html);
        self::assertStringNotContainsString($secret, $html);
    }

    public function testInvalidJsonKeepsRouteContextWithoutExposingRawBody(): void
    {
        $_ENV["APP_DEBUG"] = "true";
        $app = new ErrorTestApplication();
        $app->initialize();
        Route::post("/items/{id}", static fn() => self::fail("Invalid JSON reached the handler"));
        $response = $app->handle(new Request("POST", "/items/42", body: "{private-data",
            headers: ["Accept" => "application/json", "Content-Type" => "application/json"]));
        self::assertSame(400, $response->getStatus());
        $request = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR)["error"]["debug"]["request"];
        self::assertSame("/items/{id}", $request["route"]);
        self::assertSame("Closure", $request["controller"]);
        self::assertSame(["id" => "42"], $request["parameters"]["route"]);
        self::assertSame([], $request["parameters"]["body"]);
        self::assertStringNotContainsString("private-data", $response->getContent());
    }

    public function testRequestContextBoundsUntrustedInputAndStaysOutOfProduction(): void
    {
        $body = ["author" => "Sam", "data" => "\xff", "note" => "Bearer private", "long" => str_repeat("x", 600)];
        $body["recursive"] = &$body;
        $request = new Request("POST", "/missing?api_key=private", parsedBody: $body, headers: ["Accept" => "application/json"]);
        $debug = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $json = $debug->forStatus(404, $request)->getContent();
        $context = json_decode($json, true, flags: JSON_THROW_ON_ERROR)["error"]["debug"]["request"];
        self::assertNull($context["route"]);
        self::assertSame("Sam", $context["parameters"]["body"]["author"]);
        self::assertSame("[binary]", $context["parameters"]["body"]["data"]);
        self::assertSame("[too long]", $context["parameters"]["body"]["long"]);
        self::assertStringContainsString("[truncated]", $json);
        self::assertStringNotContainsString("private", $json);

        $production = new DefaultErrorPageHandler(new ErrorPagesOptions());
        foreach (["application/json", "text/html"] as $accept) {
            $response = $production->forStatus(404, $request->withHeader("Accept", $accept));
            self::assertStringNotContainsString("Sam", $response->getContent());
            self::assertStringNotContainsString("Request context", $response->getContent());
        }
    }

    public function testDebugJsonDistinguishesInvalidJsonFromParameterErrors(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $headers = ["Accept" => "application/json", "Content-Type" => "application/json"];
        foreach (["{broken" => "valid JSON object or array", "{}" => "parameter names and types"] as $body => $hint) {
            $request = new Request("POST", "/items", body: $body, headers: $headers);
            $response = $handler->forStatus(400, $request);
            $payload = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
            $this->assertStringContainsString($hint, $payload["error"]["debug"]["suggestion"]);
            $this->assertStringNotContainsString("{broken", $response->getContent());
        }
    }

    public function testDebugSuggestionsDistinguishMissingRoutesAndResources(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $request = new Request("GET", "/items/42");
        $missing = $handler->forStatus(404, $request);
        $resource = $handler->forException(new HttpException(404), $request);

        $this->assertStringContainsString("php atom routes:list", $missing->getContent());
        $this->assertStringContainsString("requested resource exists", $resource->getContent());
        $this->assertStringNotContainsString("<p>Run php atom routes:list", $resource->getContent());
    }

    public function testDebugPageShowsEscapedTemplateLineForParseAndExpressionErrors(): void
    {
        $path = sys_get_temp_dir() . "/atom-template-" . bin2hex(random_bytes(8)) . ".atom.html";
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $request = new Request("GET", "/example");
        try {
            foreach (["</wrong>", "{{ 1 + }}"] as $broken) {
                file_put_contents($path, "<main>\r\n<script>previewOnly()</script>\r\n{$broken}\r\n</main>");
                try {
                    (new ViewRenderer())->renderFile($path);
                    self::fail("Expected template failure.");
                } catch (ViewParseException|ViewRenderException $error) {
                    $html = $handler->forException($error, $request)->getContent();
                    self::assertStringContainsString("<h2>Template error</h2>", $html);
                    self::assertStringContainsString($path . ":3", $html);
                    self::assertStringContainsString('<div aria-current="true"><span>3</span><code>' . htmlspecialchars($broken) . '</code>', $html);
                    self::assertStringContainsString("&lt;script&gt;previewOnly()&lt;/script&gt;", $html);
                    self::assertStringNotContainsString("<script>previewOnly()</script>", $html);

                    $json = $handler->forException($error, $request->withHeader("Accept", "application/json"));
                    $debug = json_decode($json->getContent(), true, flags: JSON_THROW_ON_ERROR)["error"]["debug"];
                    self::assertSame(["file" => $path, "line" => 3], $debug["template"]);
                    self::assertStringNotContainsString("previewOnly", $json->getContent());

                    $production = new DefaultErrorPageHandler(new ErrorPagesOptions());
                    $safe = $production->forException($error, $request)->getContent();
                    self::assertStringNotContainsString($path, $safe);
                    self::assertStringNotContainsString("previewOnly", $safe);
                }
            }
        } finally {
            @unlink($path);
        }
    }

    public function testDebugControllerFailureShowsFullDependencyChain(): void
    {
        $_ENV["APP_DEBUG"] = "true";
        $app = new ErrorTestApplication();
        $app->initialize();
        Route::get("/report", [ErrorReportController::class, "show"]);
        $request = new Request("GET", "/report");
        $expected = [ErrorReportController::class, ErrorReportService::class, MissingReportStore::class];

        $response = $app->handle($request);
        self::assertSame(500, $response->getStatus());
        $html = $response->getContent();
        self::assertSame(1, substr_count($html, "<h2>Dependency resolution chain</h2>"));
        preg_match_all('/<li>(.*?)<\/li>/', $html, $steps);
        self::assertSame($expected, $steps[1]);
        $json = $app->handle($request->withHeader("Accept", "application/json"));
        $debug = json_decode($json->getContent(), true, flags: JSON_THROW_ON_ERROR)["error"]["debug"];
        self::assertSame($expected, $debug["resolutionPath"]);
        self::assertSame(1, substr_count($debug["exception message"], "Resolution path:"));
    }

    public function testWrappedResolutionPathIsEscapedAndOnlyVisibleInDebugMode(): void
    {
        try {
            Injector::create()->get("missing<store>");
            self::fail("A missing token should fail.");
        } catch (DependencyResolutionException $failure) {
            $outer = new RuntimeException("Page failed", previous: $failure);
        }

        $request = new Request("GET", "/");
        $debug = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $html = $debug->forException($outer, $request)->getContent();
        self::assertStringContainsString("<li>missing&lt;store&gt;</li>", $html);
        self::assertStringNotContainsString("missing<store>", $html);

        $production = new DefaultErrorPageHandler(new ErrorPagesOptions());
        foreach (["text/html", "application/json"] as $accept) {
            $response = $production->forException($outer, $request->withHeader("Accept", $accept));
            self::assertStringNotContainsString("missing", $response->getContent());
            self::assertStringNotContainsString("resolutionPath", $response->getContent());
        }
    }

    public function testDebugSuggestionsRecognizeWrappedFailures(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $request = new Request("GET", "/");
        $wrapped = new RuntimeException("Action failed", previous: new DependencyResolutionException("Missing service"));
        $this->assertStringContainsString("php atom services:list", $handler->forException($wrapped, $request)->getContent());
        $view = $handler->forException(new ViewRenderException("Render failed"), $request);
        $this->assertStringContainsString("template expression", $view->getContent());
    }

    public function testDebugChainShowsOriginalCauseFirstAndKeepsOuterHttpError(): void
    {
        $root = new DependencyResolutionException("Missing <Store>");
        $wrapper = new ViewRenderException("Render failed", previous: $root);
        $outer = new HttpException(503, "Service unavailable", ["Retry-After" => "10"], $wrapper);
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $response = $handler->forException($outer, new Request("GET", "/items"));
        $html = $response->getContent();

        self::assertSame(503, $response->getStatus());
        self::assertSame("10", $response->headers()->get("Retry-After"));
        self::assertStringContainsString("php atom services:list", $html);
        self::assertStringNotContainsString("Missing <Store>", $html);
        self::assertSame(3, substr_count($html, "<summary>Stack trace</summary>"));
        $sections = explode('<details class="atom-error-cause"', $html);
        self::assertCount(3, $sections);
        self::assertStringStartsWith(" open>", $sections[1]);
        self::assertStringContainsString("<strong>Root cause</strong>", $sections[1]);
        self::assertStringContainsString("Missing &lt;Store&gt;", $sections[1]);
        self::assertStringContainsString('<div aria-current="true"><span>' . $root->getLine() . '</span>', $sections[1]);
        self::assertStringStartsWith(">", $sections[2]);
        self::assertStringContainsString("<strong>Wrapped by</strong>", $sections[2]);
        self::assertStringContainsString("Render failed", $sections[2]);

        $json = $handler->forException($outer, new Request("GET", "/items", headers: ["Accept" => "application/json"]));
        $debug = json_decode($json->getContent(), true, flags: JSON_THROW_ON_ERROR)["error"]["debug"];
        self::assertSame(HttpException::class, $debug["exception"]);
        self::assertStringContainsString(__FUNCTION__ . "()", $debug["trace"]);
        self::assertSame(["Missing <Store>", "Render failed"], array_column($debug["causes"], "message"));
        self::assertSame($root->getFile(), $debug["causes"][0]["file"]);
        self::assertSame($root->getLine(), $debug["causes"][0]["line"]);
    }

    public function testProductionResponsesHideChainedExceptions(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions());
        $outer = new RuntimeException("Operation failed", previous: new \LogicException("Private cause"));
        foreach (["text/html", "application/json"] as $accept) {
            $response = $handler->forException($outer, new Request("GET", "/", headers: ["Accept" => $accept]));
            self::assertStringNotContainsString("Private cause", $response->getContent());
            self::assertStringNotContainsString("LogicException", $response->getContent());
        }
    }

    public function testJsonErrorsFollowAcceptHeader(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions());
        $request = new Request("GET", "/missing", headers: ["Accept" => "application/problem+json"]);

        $response = $handler->forStatus(404, $request);
        $payload = json_decode($response->getContent(), true);

        $this->assertSame("application/json", $response->headers()->get("Content-Type"));
        $this->assertSame(404, $payload["error"]["status"] ?? null);
        $this->assertSame("Page not found", $payload["error"]["title"] ?? null);
        $this->assertArrayNotHasKey("id", $payload["error"] ?? []);
        $this->assertArrayNotHasKey("debug", $payload["error"] ?? []);
    }

    public function testPermissionDenialKeepsTheSameCodeInHtmlAndJson(): void
    {
        $app = new ErrorTestApplication();
        $html = $app->handle(new Request("GET", "/denied", headers: ["Accept" => "text/html"]));
        $json = $app->handle(new Request("GET", "/denied", headers: ["Accept" => "application/json"]));
        $payload = json_decode($json->getContent(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(403, $html->getStatus());
        $this->assertSame("permission_denied", $html->headers()->get("X-Atom-Error-Code"));
        $this->assertSame("text/html; charset=utf-8", $html->headers()->get("Content-Type"));
        $this->assertStringContainsString("Permission denied.", $html->getContent());
        $this->assertSame(403, $json->getStatus());
        $this->assertSame("permission_denied", $json->headers()->get("X-Atom-Error-Code"));
        $this->assertSame("application/json", $json->headers()->get("Content-Type"));
        $this->assertSame("permission_denied", $payload["error"]["code"]);
    }

    public function testProductionExceptionPageDoesNotExposeExceptionDetails(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions());

        $response = $handler->forException(
            new RuntimeException("database password is secret"),
            new Request("GET", "/explode")
        );

        $this->assertSame(500, $response->getStatus());
        $this->assertStringContainsString("Something went wrong", $response->getContent());
        $this->assertStringContainsString("Reference: err_", $response->getContent());
        $this->assertStringNotContainsString("database password is secret", $response->getContent());
        $this->assertStringNotContainsString("<summary>Source code</summary>", $response->getContent());
        $this->assertStringNotContainsString(RuntimeException::class, $response->getContent());
        $this->assertStringNotContainsString("data-atom-editor-links", $response->getContent());
        $this->assertStringNotContainsString(__FILE__, $response->getContent());
    }

    public function testDebugHtmlHighlightsEscapedSourceAboveTrace(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $exception = new RuntimeException("Failure"); // <script>sourceOnly()</script>
        $html = $handler->forException($exception, new Request("GET", "/"))->getContent();

        $this->assertMatchesRegularExpression('/<summary>Source code<\/summary>.*<summary>Stack trace<\/summary>/s', $html);
        $preview = explode('<summary>Stack trace</summary>', $html, 2)[0];
        $this->assertSame(7, substr_count($preview, '<div aria-current="'));
        $this->assertSame(1, substr_count($preview, '<div aria-current="true">'));
        $this->assertStringContainsString('<div aria-current="true"><span>' . $exception->getLine() . '</span>', $html);
        $this->assertStringContainsString('<span class="php-variable">$exception</span>', $html);
        $this->assertStringContainsString('<span class="php-keyword">new</span>', $html);
        $this->assertStringContainsString('<span class="php-name">RuntimeException</span>', $html);
        $this->assertStringContainsString('<span class="php-string">&quot;Failure&quot;</span>', $html);
        $this->assertStringContainsString("&lt;script&gt;sourceOnly()&lt;/script&gt;", $html);
        $this->assertStringNotContainsString("<script>sourceOnly()", $html);

        $json = $handler->forException($exception, new Request("GET", "/", headers: ["Accept" => "application/json"]));
        $this->assertStringNotContainsString("sourceOnly", $json->getContent());
    }

    private static function traceFailure(string $argument): RuntimeException
    {
        return new RuntimeException("Trace failure");
    }

    public function testDebugTraceShowsHighlightedCallSiteWithoutRuntimeArguments(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $secret = bin2hex(random_bytes(16));
        $line = __LINE__ + 1;
        $exception = self::traceFailure($secret); // <call-site>
        $html = $handler->forException($exception, new Request("GET", "/"))->getContent();
        $trace = explode("<summary>Stack trace</summary>", $html, 2)[1];
        $first = explode("</details>", $trace, 2)[0];

        $this->assertStringContainsString('<details class="atom-error-frame">', $first);
        $this->assertStringContainsString("#0 " . self::class . "::traceFailure()", $first);
        $this->assertStringContainsString(__FILE__ . ":" . $line, $first);
        $this->assertStringContainsString('<a data-file="' . __FILE__ . '" data-line="' . $line . '">', $first);
        $this->assertStringContainsString("<script data-atom-editor-links>", $html);
        $this->assertStringContainsString('<div aria-current="true"><span>' . $line . '</span>', $first);
        $this->assertStringContainsString('<span class="php-variable">$secret</span>', $first);
        $this->assertStringContainsString("&lt;call-site&gt;", $first);
        $this->assertStringNotContainsString($secret, $html);

        $json = $handler->forException($exception, new Request("GET", "/", headers: ["Accept" => "application/json"]));
        $payload = json_decode($json->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertStringContainsString(self::class . "::traceFailure()", $payload["error"]["debug"]["trace"]);
        $this->assertStringNotContainsString($secret, $json->getContent());
        $this->assertStringNotContainsString("call-site", $json->getContent());
    }

    public function testDeepVendorTraceKeepsApplicationCallVisibleAndExpandable(): void
    {
        $root = sys_get_temp_dir() . "/atom-trace-" . bin2hex(random_bytes(8));
        $file = $root . "/vendor/call.php";
        mkdir(dirname($file), 0700, true);
        try {
            file_put_contents($file, <<<'PHP'
            <?php
            return static function (int $depth) use (&$call): RuntimeException {
                return $depth === 0 ? new RuntimeException("Deep trace") : $call($depth - 1);
            };
            PHP);
            $call = require $file;
            $exception = $call(24);
            $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true), paths: new Paths(__DIR__));
            $html = $handler->forException($exception, new Request("GET", "/"))->getContent();
            $trace = explode("<summary>Stack trace</summary>", $html, 2)[1];
            $groups = explode('<details class="atom-trace-group"', $trace);

            $this->assertStringStartsWith(' data-kind="library">', $groups[1]);
            $this->assertStringContainsString('Framework and vendor <span>24</span>', $groups[1]);
            $this->assertStringStartsWith(' open data-kind="app">', $groups[2]);
            $this->assertStringContainsString('#24 ', $groups[2]);
            $this->assertStringContainsString('<span class="php-number">24</span>', $groups[2]);
            $this->assertSame(20, substr_count($trace, '<details class="atom-error-frame">'));
            $this->assertSame(24, substr_count($groups[1], '<a data-file="'));
        } finally {
            @unlink($file);
            rmdir(dirname($file));
            rmdir($root);
        }
    }

    public function testPreviewKeepsMultilineTokenContextAndEscapesPlainTextFallback(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $path = sys_get_temp_dir() . "/atom-preview-" . bin2hex(random_bytes(8)) . ".php";
        $source = <<<'PHP'
        <?php
        /* comment
        first
        second
        <script> */
        $value = 42;
        $message = 'start
        <strong> & end';
        PHP;

        try {
            $boundary = str_repeat("x", 1000);
            $source = str_replace("second", $boundary, $source);
            file_put_contents($path, str_replace("\n", "\r\n", $source));
            $error = new \ErrorException("Preview", filename: $path, line: 6);
            $html = $handler->forException($error, new Request("GET", "/"))->getContent();
            $this->assertStringContainsString('<span class="php-comment">first</span>', $html);
            $this->assertStringContainsString('<span class="php-comment">' . $boundary . '</span>', $html);
            $this->assertStringContainsString('<span class="php-number">42</span>', $html);
            $this->assertStringContainsString('<span class="php-string">&lt;strong&gt; &amp; end', $html);
            $this->assertSame(1, substr_count($html, "<script>"));
            $this->assertStringContainsString("&lt;script&gt; */", $html);

            file_put_contents($path, str_repeat(" ", 140000) . $source);
            $plain = $handler->forException($error, new Request("GET", "/"))->getContent();
            $this->assertStringContainsString('<code>$value = 42;</code>', $plain);
            $this->assertStringContainsString("&lt;script&gt; */", $plain);
        } finally {
            @unlink($path);
        }
    }

    public function testDebugPageKeepsTraceWhenSourceIsUnavailable(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));
        $exception = new \ErrorException("Missing file", filename: __DIR__ . "/missing-file.php", line: 10);
        $html = $handler->forException($exception, new Request("GET", "/"))->getContent();

        $this->assertStringNotContainsString("<summary>Source code</summary>", $html);
        $this->assertStringContainsString("<summary>Stack trace</summary>", $html);
    }

    public function testDebugExceptionPageEscapesAndDisplaysDiagnostics(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(debug: true));

        $response = $handler->forException(
            new RuntimeException("Failed <unsafe>"),
            new Request("POST", "/explode")
        );

        $this->assertSame(500, $response->getStatus());
        $this->assertStringContainsString("RuntimeException", $response->getContent());
        $this->assertStringContainsString("Failed &lt;unsafe&gt;", $response->getContent());
        $this->assertStringNotContainsString("Suggested fix", $response->getContent());
        $this->assertStringContainsString("<summary>Stack trace</summary>", $response->getContent());
        $this->assertStringNotContainsString("Failed <unsafe>", $response->getContent());
        $this->assertStringContainsString("/explode", $response->getContent());
    }

    public function testHttpExceptionControlsStatusPublicMessageAndHeaders(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions());

        $response = $handler->forException(
            new HttpException(429, "Slow down, <guest> & friends.", ["Retry-After" => "30"]),
            new Request("POST", "/actions")
        );

        $this->assertSame(429, $response->getStatus());
        $this->assertSame("30", $response->headers()->get("Retry-After"));
        $this->assertStringContainsString("Slow down, &lt;guest&gt; &amp; friends.", $response->getContent());
        $this->assertStringNotContainsString("<guest>", $response->getContent());
    }

    public function testApplicationCatchesUnhandledRouteExceptions(): void
    {
        $app = new ErrorTestApplication();

        $response = $app->handle(new Request("GET", "/explode"));

        $this->assertSame(500, $response->getStatus());
        $this->assertStringContainsString("Something went wrong", $response->getContent());
        $this->assertStringNotContainsString("route exploded", $response->getContent());
    }

    public function testApplicationReadsDebugModeFromEnvironment(): void
    {
        putenv("APP_DEBUG=true");
        $_ENV["APP_DEBUG"] = "true";

        $app = new ErrorTestApplication();
        $response = $app->handle(new Request("GET", "/explode"));

        $this->assertStringContainsString("Diagnostics", $response->getContent());
        $this->assertStringContainsString("route exploded", $response->getContent());
        $this->assertMatchesRegularExpression(
            '/<details class="atom-trace-group" data-kind="library">.*Application\.php:\d+.*<details class="atom-trace-group" open data-kind="app">/s',
            $response->getContent()
        );
    }

    public function testModuleCanDisableDiagnosticsWhenEnvironmentEnablesDebug(): void
    {
        putenv("APP_DEBUG=true");
        $_ENV["APP_DEBUG"] = "true";

        $app = new class extends ErrorTestApplication {
            protected function modules(ModuleRegistry $modules): void
            {
                $modules->add(ErrorPages::debug(false));
            }
        };
        $response = $app->handle(new Request("GET", "/explode"));

        $this->assertSame(500, $response->getStatus());
        $this->assertStringContainsString("Something went wrong", $response->getContent());
        $this->assertStringNotContainsString("route exploded", $response->getContent());
        $this->assertStringNotContainsString("Diagnostics", $response->getContent());
    }

    public function testErrorPageUsesItsOwnComponentsAfterAnApplicationViewFails(): void
    {
        $_ENV["APP_DEBUG"] = "true";
        $app = new ErrorTestApplication();
        $app->initialize();
        $components = $app->getInjector()->get(ComponentRegistry::class);
        $this->assertFalse($components->has("ErrorPages.Layout"));
        $this->assertFalse($components->has("ErrorPages.Summary"));
        $this->assertFalse($components->has("ErrorPages.Diagnostics"));

        $components->register("ErrorPages.Layout", BrokenAppSummary::class);
        $components->register("ErrorPages.Summary", BrokenAppSummary::class);
        Route::get("/broken-view", static fn(ViewRenderer $renderer): string =>
            $renderer->render((new ViewParser())->parse("<ErrorPages.Summary />"))
        );

        $response = $app->handle(new Request("GET", "/broken-view"));

        $this->assertSame(500, $response->getStatus());
        $this->assertStringContainsString("<title>500 · Something went wrong</title>", $response->getContent());
        $this->assertStringContainsString("<h1>Something went wrong</h1>", $response->getContent());
        $this->assertStringContainsString("<dd>Application summary failed</dd>", $response->getContent());
    }

    public function testApplicationModuleCanReplaceDefaultErrorHandler(): void
    {
        $app = new CustomErrorTestApplication();

        $response = $app->handle(new Request("GET", "/missing"));

        $this->assertSame(404, $response->getStatus());
        $this->assertSame("custom:404", $response->getContent());

        $exceptionResponse = $app->handle(new Request("GET", "/explode"));

        $this->assertSame(500, $exceptionResponse->getStatus());
        $this->assertSame("custom:500", $exceptionResponse->getContent());
    }

    public function testBrokenCustomExceptionHandlerUsesCoreFallback(): void
    {
        $app = new BrokenErrorTestApplication();

        $response = $app->handle(new Request("GET", "/explode"));

        $this->assertSame(500, $response->getStatus());
        $this->assertSame("text/plain; charset=utf-8", $response->headers()->get("Content-Type"));
        $this->assertSame("Internal Server Error", $response->getContent());
    }

    public function testExceptionLoggingIncludesRequestAndRouteContextOnlyOnce(): void
    {
        $logger = new RecordingErrorPageLogger();
        $context = new InjectionContext();
        $route = RouteEntry::get("/explode", static fn(): string => "never")->name("explode");
        $context->set(MatchedRoute::class, new MatchedRoute($route));
        $handler = new DefaultErrorPageHandler(
            new ErrorPagesOptions(),
            $logger,
            $context,
            new RequestIdOptions(headerName: "X-Correlation-Id")
        );
        $previous = new RuntimeException("root cause");
        $exception = new RuntimeException("route failed", previous: $previous);
        $request = new Request("POST", "/explode", serverParams: [
            "REMOTE_ADDR" => "198.51.100.7",
        ], headers: ["X-Correlation-Id" => "request_123"]);

        $first = $handler->forException($exception, $request);
        $second = $handler->forException($exception, $request);

        $this->assertCount(1, $logger->errors);
        $log = $logger->errors[0];
        $this->assertStringContainsString($log["context"]["error_id"], $first->getContent());
        $this->assertStringContainsString($log["context"]["error_id"], $second->getContent());
        $this->assertSame("Unhandled exception", $log["message"]);
        $this->assertSame("request_123", $log["context"]["request_id"] ?? null);
        $this->assertSame("198.51.100.7", $log["context"]["client_ip"] ?? null);
        $this->assertSame("POST", $log["context"]["method"] ?? null);
        $this->assertSame("/explode", $log["context"]["path"] ?? null);
        $this->assertSame("explode", $log["context"]["route_name"] ?? null);
        $this->assertSame("/explode", $log["context"]["route_path"] ?? null);
        $this->assertSame("GET", $log["context"]["route_methods"] ?? null);
        $this->assertSame($exception, $log["context"]["exception"] ?? null);
        $this->assertSame($previous, $log["context"]["previous_exception"] ?? null);
        $this->assertStringStartsWith("err_", (string) ($log["context"]["error_id"] ?? ""));
    }

    public function testLoggingFailureDoesNotPreventExceptionRendering(): void
    {
        $handler = new DefaultErrorPageHandler(new ErrorPagesOptions(), new BrokenErrorPageLogger());

        $response = $handler->forException(
            new RuntimeException("route failed"),
            new Request("GET", "/explode")
        );

        $this->assertSame(500, $response->getStatus());
        $this->assertStringContainsString("Something went wrong", $response->getContent());
    }
}

interface MissingReportStore {}

final readonly class ErrorReportService
{
    public function __construct(public MissingReportStore $store) {}
}

final readonly class ErrorReportController
{
    public function __construct(
        #[\Atom\Di\Attributes\Inject(ErrorReportService::class)]
        public ErrorReportService $service
    ) {}

    public function show(): string
    {
        return "Report";
    }
}

final class ErrorContextController
{
    public function reset(string $token): never
    {
        throw new RuntimeException("Reset failed");
    }
}

class ErrorTestApplication extends Application
{
    protected function services(ServiceProviderRegistry $providers): void
    {
        $providers->add(PageServices::class);
    }

    protected function bootstrap(Injector $injector): void
    {
        Route::get("/explode", static function (): never {
            throw new RuntimeException("route exploded");
        });
        Route::get("/denied", static function (): never {
            throw new HttpException(403, "Permission denied.");
        });
    }
}

final class BrokenAppSummary implements ComponentInterface
{
    public function render(): never
    {
        throw new RuntimeException("Application summary failed");
    }
}

final class CustomErrorTestApplication extends ErrorTestApplication
{
    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new CustomErrorModule());
    }
}

final class BrokenErrorTestApplication extends ErrorTestApplication
{
    protected function modules(ModuleRegistry $modules): void
    {
        $modules->add(new BrokenErrorModule());
    }
}

final readonly class CustomErrorModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->bind(ErrorPageHandlerInterface::class)->toValue(new CustomErrorHandler());
    }
}

final readonly class BrokenErrorModule implements ModuleInterface
{
    public function register(ModuleContext $context): void
    {
        $context->bind(ErrorPageHandlerInterface::class)->toValue(new BrokenErrorHandler());
    }
}

final readonly class CustomErrorHandler implements ErrorPageHandlerInterface
{
    public function forStatus(int $status, Request $request, array $headers = []): Response
    {
        return (new Response())->status($status)->withHeaders($headers)->content("custom:{$status}");
    }

    public function forException(Throwable $exception, Request $request): Response
    {
        return (new Response())->status(500)->content("custom:500");
    }
}

final readonly class BrokenErrorHandler implements ErrorPageHandlerInterface
{
    public function forStatus(int $status, Request $request, array $headers = []): Response
    {
        throw new RuntimeException("error renderer failed");
    }

    public function forException(Throwable $exception, Request $request): Response
    {
        throw new RuntimeException("error renderer failed");
    }
}

final class RecordingErrorPageLogger extends AbstractLogger
{
    /** @var list<array{message: string, context: array<string, mixed>}> */
    public array $errors = [];

    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        $this->errors[] = ["message" => (string) $message, "context" => $context];
    }
}

final class BrokenErrorPageLogger extends AbstractLogger
{
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        throw new RuntimeException("log unavailable");
    }
}
