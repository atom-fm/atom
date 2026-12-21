<?php

declare(strict_types=1);

namespace Atom\Tests\ApiExplorer;

use Atom\Api\ApiModelBuilder;
use Atom\Api\Attributes\ArrayOf;
use Atom\Api\Attributes\ErrorResponse;
use Atom\Api\Attributes\ResponseOf;
use Atom\Modules\ApiExplorer\ApiExplorer;
use Atom\Modules\ApiExplorer\ApiExplorerController;
use Atom\Modules\ApiExplorer\ApiExplorerOptions;
use Atom\Modules\ApiExplorer\ApiExplorerRedirectHandler;
use Atom\Application;
use Atom\Console\BufferedConsoleOutput;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Dispatcher\Dispatcher;
use Atom\Hydrator\Attributes\Dto;
use Atom\Hydrator\Attributes\FromBody;
use Atom\Hydrator\Attributes\FromQuery;
use Atom\Hydrator\Attributes\FromRoute;
use Atom\Http\Response;
use Atom\Http\HttpStatus;
use Atom\Http\Request;
use Atom\Router\MatchedRoute;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use Atom\Validation\Rules\MaxLength;
use Atom\Validation\Rules\Required;
use PHPUnit\Framework\TestCase;

final class ApiExplorerTest extends TestCase
{
    protected function setUp(): void
    {
        Application::$app = null;
    }

    protected function tearDown(): void
    {
        Application::$app = null;
    }

    public function testRegistersExplorerRoute(): void
    {
        $router = new Router();
        $entry = ApiExplorer::register($router, "/dev/api");

        $this->assertSame("/dev/api", $entry->getFullPath());
        $this->assertSame("GET", $entry->getMethod());
        $this->assertSame(ApiExplorerRedirectHandler::class, $entry->getRouteAction()->controllerType);
        $this->assertSame("redirect", $entry->getRouteAction()->methodName);
    }

    public function testRegisterReturnsTheRedirectForTheCurrentMount(): void
    {
        $router = new Router();
        ApiExplorer::register($router, "/first", "/v1");
        $second = ApiExplorer::register($router, "/second", "/v2");

        self::assertSame($this->routeByPath($router, "/second"), $second);
        self::assertSame("/v2", $second->getMetadataOfType(ApiExplorerOptions::class)->apiPathPrefix);
    }

    public function testCreatesExplorerModule(): void
    {
        $router = new Router();
        ApiExplorer::module()->register(new \Atom\Module\ModuleContext(
            $router,
            \Atom\Di\Injector::create(),
            new \Atom\View\Component\ComponentRegistry(),
            "/dev/api"
        ));

        $entry = $this->routeByName($router, "atom.api-explorer");
        $apiResources = $this->routeByPath($router, "/dev/api/resources/{path*}");
        $page = $this->routeByPath($router, "/dev/api/explorer");

        $this->assertSame("/dev/api", $entry->getFullPath());
        $this->assertSame("/dev/api/resources/{path*}", $apiResources->getFullPath());
        $this->assertSame(ApiExplorerRedirectHandler::class, $entry->getRouteAction()->controllerType);
        $this->assertSame("redirect", $entry->getRouteAction()->methodName);
        $this->assertSame("/dev/api/resources", $entry->getMetadataOfType(ApiExplorerOptions::class)->resourcePath);
        $this->assertSame("/dev/api/explorer", $entry->getMetadataOfType(ApiExplorerOptions::class)->pagePath);
        $this->assertNull($entry->getMetadataOfType(ApiExplorerOptions::class)->apiPathPrefix);
        $this->assertNull($page->getMetadataOfType(ApiExplorerOptions::class)?->apiPathPrefix);
        $this->assertSame(ApiExplorerController::class, $page->getRouteAction()->controllerType);
    }

    public function testServesPackagedExplorerAtCustomMount(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $this->registerDocumentedApiRoutes($app->getRouter());
        $app->registerModule(ApiExplorer::module(), "/dev/api");

        $response = $app->handle(new Request("GET", "/dev/api/explorer", ["id" => 1]));
        $this->assertSame(200, $response->getStatus());
        $html = $response->getContent();
        $this->assertStringContainsString('id="api-explorer"', $html);
        $this->assertStringNotContainsString("__EXPLORER_ASSETS__", $html);
        $this->assertStringNotContainsString("/api/articles", $html);
        $this->assertStringNotContainsString("<form", $html);
        foreach (["explorer.js", "explorer.css", "tabler.min.css", "favicon.svg"] as $asset) {
            $path = "/dev/api/resources/dist/" . $asset;
            $this->assertStringContainsString($path, $html);
            $this->assertSame(200, $app->handle(new Request("GET", $path))->getStatus());
        }
    }

    public function testExportMatchesMountedCatalogWithSchemasAndVisibilityRules(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $this->registerDocumentedApiRoutes($app->getRouter());
        $app->getRouter()->add(RouteEntry::get("/api/hidden", fn() => true)->api()->metadata(new \Atom\Api\ApiHidden()));
        $app->getRouter()->add(RouteEntry::get("/elsewhere", fn() => true)->api());
        $app->registerModule(ApiExplorer::module("/api"), "/dev/api");
        $catalog = $app->handle(new Request("GET", "/dev/api/explorer/catalog"))->getContent();
        $directory = sys_get_temp_dir() . "/atom-export-" . bin2hex(random_bytes(8));
        $app->getPaths()->alias("mock", $directory);
        $file = $directory . "/catalog.json";
        $output = new BufferedConsoleOutput();

        try {
            $code = $app->getConsole()->run(["atom", "api:export", "--output=@mock/catalog.json"], $output);
            self::assertSame(0, $code, $output->errors());
            self::assertStringContainsString("Exported 3 endpoints", $output->output());
            self::assertJsonStringEqualsJsonFile($file, $catalog);
        } finally {
            if (is_file($file)) unlink($file);
            if (is_dir($directory)) rmdir($directory);
        }
    }

    public function testExportWorksWithoutExplorerAndPreservesLastFileOnEncodingFailure(): void
    {
        $app = new Application();
        $app->initialize();
        $router = $app->getRouter();
        $router->add(RouteEntry::get("/v1/ping", static fn() => self::fail("Handler executed"))->api());
        $router->add(RouteEntry::get("/v10/ping", static fn() => true)->api());
        $file = sys_get_temp_dir() . "/atom-catalog-" . bin2hex(random_bytes(8)) . ".json";
        $output = new BufferedConsoleOutput();
        $args = ["atom", "api:export", $file, "--prefix=/v1"];

        try {
            self::assertSame(0, $app->getConsole()->run($args, $output), $output->errors());
            $json = file_get_contents($file);
            self::assertSame(["/v1/ping"], array_column(json_decode($json, true)["endpoints"], "path"));

            $router->add(RouteEntry::get("/v1/bad", static fn() => true)->api()->description("\xff"));
            self::assertSame(1, $app->getConsole()->run($args, $output));
            self::assertNotEmpty($output->errors());
            self::assertSame($json, file_get_contents($file));
        } finally {
            if (is_file($file)) unlink($file);
        }
    }

    public function testExportRejectsDirectoryAsOutput(): void
    {
        $app = new Application();
        $app->initialize();
        $output = new BufferedConsoleOutput();
        self::assertSame(1, $app->getConsole()->run(["atom", "api:export", __DIR__], $output));
        self::assertStringContainsString("Specify a file path", $output->errors());
    }

    public function testCatalogRejectsMissingExplorerConfiguration(): void
    {
        $route = new MatchedRoute(RouteEntry::get("/catalog", [ApiExplorerController::class, "catalog"]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage("API Explorer route is missing configuration.");
        (new ApiExplorerController())->catalog(new Router(), new ApiModelBuilder(), $route, new Response());
    }

    public function testCatalogIncludesDocumentedFieldsAndErrors(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $this->registerDocumentedApiRoutes($app->getRouter());
        $app->getRouter()->add(RouteEntry::get("/api/dashboard", fn(): string => ""));
        $app->registerModule(ApiExplorer::module(), "/dev/api");

        $catalog = $app->handle(new Request("GET", "/dev/api/explorer/catalog"))->getContent();
        $this->assertStringNotContainsString("dashboard", $catalog);
        foreach (["articles.index", "page", "author", "422", "Request body failed validation.", "Article was not found."] as $value) {
            $this->assertStringContainsString($value, $catalog);
        }
    }

    public function testTryDispatchesJsonBody(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $app->getRouter()->add(
            RouteEntry::post("/api/echo",
                fn(#[FromBody("name")] string $input, #[FromBody] int $count): array => ["name" => $input, "count" => $count]
            )->api()
        );
        $app->registerModule(ApiExplorer::module(), "/dev/api");

        $direct = new Request("POST", "/api/echo", body: '{"name":"Atom","count":1}', serverParams: [
            "CONTENT_TYPE" => "application/json; charset=utf-8",
        ]);
        $dispatcher = $app->getInjector()->get(Dispatcher::class, new InjectionContext());
        $this->assertSame('{"name":"Atom","count":1}', $dispatcher->handle($direct)->getContent());
        $malformed = new Request("POST", "/api/echo", body: '{"name":', headers: [
            "Content-Type" => "application/json",
        ]);
        $this->assertSame(400, $dispatcher->handle($malformed)->getStatus());
        foreach (['{"name":"Atom"}', '{"name":"Atom","count":"1"}', '{"name":"Atom","count":1.0}'] as $body) {
            $invalid = new Request("POST", "/api/echo", body: $body, headers: ["Content-Type" => "application/json"]);
            $response = $dispatcher->handle($invalid);
            $this->assertSame(422, $response->getStatus());
            $this->assertSame('{"error":"Invalid or missing body field: count"}', $response->getContent());
        }

        $request = new Request("POST", "/dev/api/explorer/try", [], [
            "method" => "POST",
            "url" => "/api/echo",
            "body" => '{"name":"Atom","count":1}',
        ]);
        $preview = json_decode($app->handle($request)->getContent(), true)["preview"];
        $this->assertStringContainsString('HTTP 200 OK', $preview);
        $this->assertStringContainsString('"name": "Atom"', $preview);
    }

    public function testInvalidPreviewUrlReturnsBadRequestWithReasonPhrase(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $app->registerModule(ApiExplorer::module(), "/dev/api");

        $request = new Request("POST", "/dev/api/explorer/try", [], [
            "method" => "GET",
            "url" => "https://example.test:99999/",
            "body" => "",
        ]);
        $preview = json_decode($app->handle($request)->getContent(), true)["preview"];
        self::assertSame("HTTP 400 Bad Request\n\nInvalid request URL.", $preview);
    }

    public function testTryForwardsQueryParameters(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $app->getRouter()->add(
            RouteEntry::get("/api/echo",
                fn(Request $request): array => ["name" => $request->query()->string("name")]
            )->api()
        );
        $app->registerModule(ApiExplorer::module(), "/dev/api");

        $request = new Request("POST", "/dev/api/explorer/try", [], [
            "method" => "GET",
            "url" => "/api/echo?name=Atom",
            "body" => "{}",
        ]);
        $preview = json_decode($app->handle($request)->getContent(), true)["preview"];
        $this->assertStringContainsString('HTTP 200 OK', $preview);
        $this->assertStringContainsString('"name": "Atom"', $preview);
    }

    public function testInvalidRouteParameterReturnsBadRequestBeforeLookup(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $app->getRouter()->add(
            RouteEntry::get("/api/pokemon/{id}",
                static function (#[FromRoute("id")] int $pokemonId): Response {
                    $response = new Response();

                    return $pokemonId === 25
                        ? $response->json(["id" => $pokemonId])
                        : $response->status(404)->json(["error" => "Pokémon not found"]);
                }
            )->api()
        );
        $app->registerModule(ApiExplorer::module(), "/dev/api");
        $dispatcher = $app->getInjector()->get(Dispatcher::class, new InjectionContext());

        $this->assertSame(400, $dispatcher->handle(new Request("GET", "/api/pokemon/nope"))->getStatus());
        $this->assertSame(404, $dispatcher->handle(new Request("GET", "/api/pokemon/999"))->getStatus());
        $this->assertSame('{"id":25}', $dispatcher->handle(new Request("GET", "/api/pokemon/25"))->getContent());

        $explorer = new Request("POST", "/dev/api/explorer/try", [], [
            "method" => "GET",
            "url" => "/api/pokemon/nope",
        ]);
        $this->assertStringContainsString("HTTP 400", $dispatcher->handle($explorer)->getContent());
    }

    public function testSpaCatalogAndTryUseModuleRoutes(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $app->getRouter()->add(RouteEntry::get("/v1/ping", fn(): array => ["ok" => true])->api());
        $app->getRouter()->add(RouteEntry::get("/elsewhere", fn(): string => "")->api());
        $app->registerModule(ApiExplorer::module("/v1"), "/dev/api");

        $catalog = $app->handle(new Request("GET", "/dev/api/explorer/catalog"));
        $this->assertSame(200, $catalog->getStatus());
        $this->assertSame(["/v1/ping"], array_column(json_decode($catalog->getContent(), true)["endpoints"], "path"));
        $result = $app->handle(new Request("POST", "/dev/api/explorer/try", [], ["url" => "/v1/ping"]));
        $this->assertStringContainsString("HTTP 200 OK", json_decode($result->getContent(), true)["preview"]);
    }

    public function testTryRespectsCatalogVisibility(): void
    {
        $app = new ApiExplorerTestApplication();
        $app->initialize();
        $router = $app->getRouter();
        $router->add(RouteEntry::get("/v1/visible", fn(): array => ["object" => (object) []])->api());
        $router->add(RouteEntry::get("/v1/private", fn(): string => "private")->api()->metadata(new \Atom\Api\ApiHidden()));
        $router->add(RouteEntry::get("/v1/page", fn(): string => "page"));
        $router->add(RouteEntry::get("/v10/other", fn(): string => "other")->api());
        $app->registerModule(ApiExplorer::module("/v1"), "/dev/api");

        foreach (["/v1/private", "/v1/page", "/v10/other", "/dev/api/explorer"] as $url) {
            $request = new Request("POST", "/dev/api/explorer/try", [], ["url" => $url]);
            $this->assertStringContainsString("HTTP 404", $app->handle($request)->getContent());
        }
        $request = new Request("POST", "/dev/api/explorer/try", [], ["url" => "/v1/visible"]);
        $preview = json_decode($app->handle($request)->getContent(), true)["preview"];
        $this->assertStringContainsString('"object": {}', $preview);
    }

    public function testExplorerRootRedirectsToPage(): void
    {
        $router = new Router();
        $entry = ApiExplorer::register($router, "/atom/api");
        $action = $entry->getRouteAction();

        $this->assertSame(ApiExplorerRedirectHandler::class, $action->controllerType);
        $this->assertSame("redirect", $action->methodName);

        $response = (new ApiExplorerRedirectHandler())->redirect(new MatchedRoute($entry), new Response());

        $this->assertSame(302, $response->getStatus());
        $this->assertSame(["/atom/api/explorer"], $response->headers()->all("Location"));
    }

    private function registerDocumentedApiRoutes(Router $router): void
    {
        $router->add(
            RouteEntry::get("/api/articles", [ApiExplorerArticlesController::class, "index"])
                ->api()
                ->name("articles.index")
                ->description("Returns published articles with optional search and paging.")
        );
        $router->add(
            RouteEntry::post("/api/articles", [ApiExplorerArticlesController::class, "create"])
                ->api()
                ->name("articles.create")
                ->description("Creates a draft article and returns the stored model.")
        );
        $router->add(
            RouteEntry::delete("/api/articles/{id}", [ApiExplorerArticlesController::class, "delete"])
                ->api()
                ->name("articles.item")
                ->description("Reads, updates, or deletes a single article.")
        );
    }

    private function routeByName(Router $router, string $name): RouteEntry
    {
        foreach ($router->getAllRoutes() as $route) {
            if ($route->getName() === $name) {
                return $route;
            }
        }

        $this->fail("Route '{$name}' was not registered.");
    }

    private function routeByPath(Router $router, string $path): RouteEntry
    {
        foreach ($router->getAllRoutes() as $route) {
            if ($route->getFullPath() === $path) {
                return $route;
            }
        }

        $this->fail("Route '{$path}' was not registered.");
    }
}

final class ApiExplorerTestApplication extends Application
{
    protected function bootstrap(Injector $injector): void
    {
    }
}

final class ApiExplorerArticlesController
{
    #[ResponseOf(ApiExplorerArticleResponse::class)]
    public function index(ApiExplorerArticleListRequest $query): ApiExplorerPageResponse
    {
        return new ApiExplorerPageResponse();
    }

    #[ErrorResponse(HttpStatus::UnprocessableContent, ApiExplorerValidationErrorResponse::class, "Request body failed validation.")]
    public function create(ApiExplorerCreateArticleRequest $request): ApiExplorerArticleResponse
    {
        return new ApiExplorerArticleResponse();
    }

    #[ErrorResponse(404, ApiExplorerNotFoundResponse::class, "Article was not found.")]
    public function delete(#[FromRoute] int $id): ApiExplorerArticleResponse
    {
        return new ApiExplorerArticleResponse();
    }
}

#[Dto]
final class ApiExplorerArticleListRequest
{
    #[FromQuery("q")]
    public ?string $search = null;

    #[FromQuery]
    public int $page = 1;
}

#[Dto]
final class ApiExplorerCreateArticleRequest
{
    #[FromBody]
    #[Required]
    #[MaxLength(120)]
    public string $title;
}

final class ApiExplorerPageResponse
{
    #[ArrayOf]
    public array $items = [];

    public int $total;
    public int $page;
}

final class ApiExplorerArticleResponse
{
    public int $id;
    public string $title;
    public ApiExplorerAuthorResponse $author;
}

final class ApiExplorerAuthorResponse
{
    public int $id;
    public string $name;
}

final class ApiExplorerValidationErrorResponse
{
    public string $message;

    #[ArrayOf(ApiExplorerValidationErrorItemResponse::class)]
    public array $errors = [];
}

final class ApiExplorerValidationErrorItemResponse
{
    public string $field;
    public string $message;
}

final class ApiExplorerNotFoundResponse
{
    public string $message;
}
