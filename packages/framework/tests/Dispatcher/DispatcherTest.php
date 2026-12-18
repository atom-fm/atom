<?php

declare(strict_types=1);

namespace Atom\Tests\Dispatcher;

use Atom\Api\ApiModelBuilder;
use Atom\Di\Bindings;
use Atom\Di\InjectionContext;
use Atom\Di\Injector;
use Atom\Dispatcher\MiddlewarePipeline;
use Atom\Dispatcher\Dispatcher;
use Atom\Dispatcher\DispatcherServices;
use Atom\Dispatcher\ResponseResultInterface;
use Atom\Dispatcher\ResultConverter;
use Atom\Dispatcher\ResultHandlerRegistry;
use Atom\Http\ErrorPageHandlerInterface;
use Atom\Http\MiddlewareInterface;
use Atom\Http\Request;
use Atom\Http\RequestHandlerInterface;
use Atom\Http\Response;
use Atom\Http\TrustedProxyMiddleware;
use Atom\Http\TrustedProxyOptions;
use Atom\Http\UploadedFile;
use Atom\Hydrator\Attributes\Dto;
use Atom\Hydrator\Attributes\FromBody;
use Atom\Hydrator\Attributes\FromFile;
use Atom\Hydrator\Attributes\FromHeader;
use Atom\Hydrator\Attributes\FromQuery;
use Atom\Hydrator\Attributes\FromRoute;
use Atom\Modules\ErrorPages\DefaultErrorPageHandler;
use Atom\Modules\ErrorPages\ErrorPagesOptions;
use Atom\Router\RouteEntry;
use Atom\Router\Router;
use PHPUnit\Framework\TestCase;

final class DispatcherTest extends TestCase
{
    public function testMiddlewarePipelineCanBeReused(): void
    {
        $middleware = new CountingMiddleware();
        $pipeline = new MiddlewarePipeline([2 => $middleware], new TextHandler("done"));

        $first = $pipeline->handle(new Request("GET", "/"));
        $second = $pipeline->handle(new Request("GET", "/"));

        $this->assertSame("done", $first->getContent());
        $this->assertSame("done", $second->getContent());
        $this->assertSame(2, $middleware->count);
    }

    public function testResultConverterReturnsResponseResultDirectly(): void
    {
        $response = new Response();
        $converter = $this->converter($response);

        $this->assertSame($response, $converter->toResponse($response));
    }

    public function testResultConverterUsesResponseResultInterface(): void
    {
        $response = new Response();
        $converter = $this->converter($response);

        $result = $converter->toResponse(new ResponseResult());

        $this->assertSame("response-result", $result->getContent());
    }

    public function testSharedResultRegistryUsesTheResponseFromEachContext(): void
    {
        $injector = new Injector();
        $converter = new ResultConverter($injector, new Response(), new ResultHandlerRegistry($injector));
        $first = new InjectionContext();
        $second = new InjectionContext();
        $first->set(Response::class, $firstResponse = new Response());
        $second->set(Response::class, $secondResponse = new Response());

        self::assertSame($firstResponse, $converter->toResponse("first", $first));
        self::assertSame($secondResponse, $converter->toResponse("second", $second));
        self::assertSame("first", $firstResponse->getContent());
        self::assertSame("second", $secondResponse->getContent());
    }

    public function testResultConverterUsesCommonResultHandlers(): void
    {
        $response = new Response();
        $converter = $this->converter($response);

        $result = $converter->toResponse(["name" => "Atom"]);

        $this->assertSame('{"name":"Atom"}', $result->getContent());
        $this->assertSame("application/json", $result->headers()->get("Content-Type"));
    }

    public function testResultConverterConvertsJsonSerializableAndStdClassToJson(): void
    {
        $jsonSerializable = $this->converter(new Response())->toResponse(new JsonSerializableResult());
        $object = new \stdClass();
        $object->name = "Atom";
        $stdClass = $this->converter(new Response())->toResponse($object);

        $this->assertSame('{"name":"Atom"}', $jsonSerializable->getContent());
        $this->assertSame('{"name":"Atom"}', $stdClass->getContent());
    }

    public function testResultConverterDoesNotJsonEncodeArbitraryObjects(): void
    {
        $result = $this->converter(new Response())->toResponse(new PlainObjectResult());

        $this->assertSame("plain-object", $result->getContent());
    }

    public function testDispatcherReturnsNotFoundResponseForMissingRoute(): void
    {
        $dispatcher = $this->dispatcher(new Router());

        $response = $dispatcher->handle(new Request("GET", "/favicon.ico"));

        $this->assertSame(404, $response->getStatus());
        $this->assertStringContainsString("Page not found", $response->getContent());
        $this->assertSame("text/html; charset=utf-8", $response->headers()->get("Content-Type"));
    }

    public function testDispatcherReturnsMethodNotAllowedResponse(): void
    {
        $router = new Router();
        $router->add(RouteEntry::post("/articles", fn(): string => "created"));
        $router->add(RouteEntry::create(["post", "pAtCh"], "/articles", static fn(): string => "updated"));
        $dispatcher = $this->dispatcher($router);

        $response = $dispatcher->handle(new Request("GET", "/articles"));

        $this->assertSame(405, $response->getStatus());
        $this->assertSame("POST, PATCH", $response->headers()->get("Allow"));
        $this->assertStringContainsString("Method not allowed", $response->getContent());
    }

    public function testDispatcherTreatsAtomNavigationPostAsEffectiveGet(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/articles", fn(Request $request): string => $request->getMethod() . ":" . $request->post()->string("_state")));
        $dispatcher = $this->dispatcher($router);

        $response = $dispatcher->handle(new Request(
            "POST",
            "/articles",
            parsedBody: ["_state" => "abc"],
            headers: [
                "X-Atom-Intent" => "navigate",
                "X-Atom-Method" => "GET",
            ]
        ));

        $this->assertSame(200, $response->getStatus());
        $this->assertSame("GET:abc", $response->getContent());
    }

    public function testDispatcherDoesNotTreatOrdinaryPostAsEffectiveGet(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/articles", fn(): string => "index"));
        $dispatcher = $this->dispatcher($router);

        $response = $dispatcher->handle(new Request("POST", "/articles"));

        $this->assertSame(405, $response->getStatus());
    }

    public function testRouteMiddlewareConstructorReceivesEffectiveNavigationRequest(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/articles", static fn(Request $request): string =>
            $request->headers()->get("X-Navigation", "") . ":" . $request->getMethod()
        )->middleware(NavigationRequestMiddleware::class));

        $response = $this->dispatcher($router)->handle(new Request("POST", "/articles", parsedBody: ["_state" => "abc"], headers: [
            "X-Atom-Intent" => "navigate",
            "X-Atom-Method" => "GET",
        ]));

        self::assertSame("GET:abc:GET", $response->getContent());
    }

    public function testRouteInjectionReceivesRequestDerivedByMiddleware(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get(
            "/proxy",
            fn(Request $request): string => $request->getScheme() . "://" . $request->getHost()
        )->middleware(new TrustedProxyMiddleware(new TrustedProxyOptions("10.0.0.0/8"))));
        $dispatcher = $this->dispatcher($router);

        $response = $dispatcher->handle(new Request(
            "GET",
            "/proxy",
            serverParams: ["REMOTE_ADDR" => "10.0.0.4"],
            headers: [
                "X-Forwarded-Proto" => "https",
                "X-Forwarded-Host" => "app.example.com",
            ]
        ));

        $this->assertSame("https://app.example.com", $response->getContent());
    }

    public function testDispatcherHydratesReadonlyConstructorDtoForRouteAction(): void
    {
        $router = new Router();
        $router->add(RouteEntry::post(
            "/users/{id}",
            fn(DispatcherConstructorDto $dto): string => "{$dto->id}:{$dto->name}:{$dto->enabled}"
        ));
        $dispatcher = $this->dispatcher($router);

        $response = $dispatcher->handle(new Request(
            "POST",
            "/users/42",
            parsedBody: ["full_name" => " Atom ", "enabled" => "yes"]
        ));

        $this->assertSame("42:Atom:1", $response->getContent());
    }

    public function testDispatcherReturnsBadRequestForInvalidQueryArgument(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/users", static fn(#[FromQuery] int $page): string => "page-{$page}"));
        $dispatcher = $this->dispatcher($router);

        $valid = $dispatcher->handle(new Request("GET", "/users", queryParams: ["page" => "2"]));
        $invalid = $dispatcher->handle(new Request("GET", "/users", queryParams: ["page" => "invalid"]));

        $this->assertSame(200, $valid->getStatus());
        $this->assertSame("page-2", $valid->getContent());
        $this->assertSame(400, $invalid->getStatus());
    }

    public function testNamedUrlRoundTripsEncodedSegmentsThroughDispatcher(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/café/{slug}", static fn(string $slug): string => $slug)->name("article"));

        foreach (["a/b", "a%20b", "tea &/#?+", " a ", "čaj"] as $slug) {
            $url = $router->url("article", ["slug" => $slug]);
            $response = $this->dispatcher($router)->handle(new Request("GET", str_replace("café", "caf%C3%A9", $url)));
            self::assertSame(200, $response->getStatus(), $url);
            self::assertSame($slug, $response->getContent());
        }
    }

    public function testScriptDirectoryIsRemovedOnlyAsACompleteLeadingPath(): void
    {
        $router = new Router();
        foreach (["/", "/articles", "/other/public/articles", "/app/publicity/articles"] as $path) {
            $router->add(RouteEntry::get($path, static fn(): string => $path));
        }

        foreach ([
            "/app/public" => "/",
            "/app/public/articles?sort=new" => "/articles",
            "/other/public/articles" => "/other/public/articles",
            "/app/publicity/articles" => "/app/publicity/articles",
        ] as $uri => $expected) {
            $request = new Request("GET", $uri, serverParams: ["SCRIPT_NAME" => "/app/public/index.php"]);
            self::assertSame($expected, $this->dispatcher($router)->handle($request)->getContent(), $uri);
        }
    }

    public function testEncodedScriptDirectoryPreservesRouteSegmentBoundaries(): void
    {
        $router = new Router();
        $router->add(RouteEntry::get("/items/{id}", static fn(string $id): string => $id));
        $server = ["SCRIPT_NAME" => "/my app/café/index.php"];
        $request = new Request("GET", "/my%20app/caf%C3%A9/items/a%252Fb?sort=new", serverParams: $server);
        self::assertSame("a%2Fb", $this->dispatcher($router)->handle($request)->getContent());

        $request = new Request("GET", "/my%20app%2Fcaf%C3%A9/items/42", serverParams: $server);
        self::assertSame(404, $this->dispatcher($router)->handle($request)->getStatus());
    }

    public function testControllerConstructorAndActionShareInputBindingAndRequestScope(): void
    {
        $router = new Router();
        $router->add(RouteEntry::post("/stores/{store}", [BoundInputController::class, "save"])->api());
        $request = new Request("POST", "/stores/42",
            queryParams: ["store" => "99", "request" => "ignored", "page" => "3", "filter" => " draft "],
            body: '{"count":2,"title":" Book ","store":13}',
            headers: ["Content-Type" => "application/json", "X-Region" => "EU"]
        );
        $response = $this->dispatcher($router)->handle($request);

        self::assertSame(200, $response->getStatus());
        self::assertSame("42:42:3:2:EU:Book: draft :10:same", $response->getContent());
        $fields = (new ApiModelBuilder())->describe($router)->endpoints[0]->requestFields;
        self::assertSame(["store", "page", "count", "X-Region", "title", "filter", "limit"], array_column($fields, "sourceName"));
        self::assertSame(["route", "query", "body", "header", "body", "query", "query"], array_column($fields, "source"));
        self::assertFalse($fields[6]->required);
    }

    public function testInvalidControllerConstructorInputUsesTheSameErrorsAsActions(): void
    {
        $router = new Router();
        $router->add(RouteEntry::post("/stores/{store}", [BoundInputController::class, "save"]));
        foreach ([
            ["bad", "1", "2", 400],
            ["42", "bad", "2", 400],
            ["42", "1", '"2"', 422],
        ] as [$store, $page, $count, $status]) {
            $request = new Request("POST", "/stores/{$store}", queryParams: ["page" => $page],
                body: '{"title":"Book","count":' . $count . '}',
                headers: ["Content-Type" => "application/json", "X-Region" => "EU"]
            );
            self::assertSame($status, $this->dispatcher($router)->handle($request)->getStatus());
        }
    }

    public function testInvokableControllerBindsUploadedFileAndConstructorDefault(): void
    {
        $router = new Router();
        $router->add(RouteEntry::post("/upload", UploadController::class));
        $request = new Request("POST", "/upload", files: [
            "document" => ["name" => "report.pdf", "tmp_name" => "tmp", "size" => 10, "error" => UPLOAD_ERR_OK],
        ]);

        self::assertSame("draft:report.pdf", $this->dispatcher($router)->handle($request)->getContent());
        $missing = $this->dispatcher($router)->handle(new Request("POST", "/upload"));
        self::assertSame(422, $missing->getStatus());
    }

    private function converter(Response $response): ResultConverter
    {
        $bindings = Bindings::create();
        $bindings->value(Response::class, $response);

        $injector = new Injector($bindings);
        return new ResultConverter($injector, $response, new ResultHandlerRegistry($injector));
    }

    private function dispatcher(Router $router): Dispatcher
    {
        $bindings = Bindings::create();
        (new DispatcherServices())->register($bindings);
        $bindings->value(Router::class, $router);
        $bindings->value(
            ErrorPageHandlerInterface::class,
            new DefaultErrorPageHandler(new ErrorPagesOptions())
        );

        return Injector::create($bindings)->get(Dispatcher::class);
    }
}

final readonly class NavigationRequestMiddleware implements MiddlewareInterface
{
    public function __construct(private Request $original) {}

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $navigation = $this->original->getMethod() . ":" . $this->original->post()->string("_state");
        return $handler->handle($request->withHeader("X-Navigation", $navigation));
    }
}

final readonly class UploadController
{
    public function __construct(#[FromQuery("mode")] private string $status = "draft")
    {
    }

    public function __invoke(#[FromFile("document")] UploadedFile $file): string
    {
        return $this->status . ":" . $file->name;
    }
}

final readonly class BoundInputController
{
    public function __construct(
        private Request $request,
        #[FromRoute("store")] private int $storeId,
        #[FromQuery("page")] private int $pageNumber,
        #[FromBody] private int $count,
        #[FromHeader("X-Region")] private string $region
    ) {
    }

    public function save(
        Request $request,
        int $store,
        #[FromBody] string $title,
        #[FromQuery] ?string $filter = null,
        #[FromQuery] int $limit = 10
    ): string {
        $scope = $this->request === $request ? "same" : "different";
        return "{$this->storeId}:{$store}:{$this->pageNumber}:{$this->count}:{$this->region}:{$title}:{$filter}:{$limit}:{$scope}";
    }
}

final class CountingMiddleware implements MiddlewareInterface
{
    public int $count = 0;

    public function process(Request $request, RequestHandlerInterface $handler): Response
    {
        $this->count++;
        return $handler->handle($request);
    }
}

final readonly class TextHandler implements RequestHandlerInterface
{
    public function __construct(private string $text)
    {
    }

    public function handle(Request $request): Response
    {
        return (new Response())->content($this->text);
    }
}

final readonly class ResponseResult implements ResponseResultInterface
{
    public function toResponse(Injector $injector, InjectionContext $context): Response
    {
        return (new Response())->content("response-result");
    }
}

final readonly class JsonSerializableResult implements \JsonSerializable
{
    public function jsonSerialize(): mixed
    {
        return ["name" => "Atom"];
    }
}

final readonly class PlainObjectResult
{
    public function __toString(): string
    {
        return "plain-object";
    }
}

#[Dto]
final readonly class DispatcherConstructorDto
{
    public function __construct(
        #[FromRoute]
        public int $id,
        #[FromBody("full_name")]
        public string $name,
        #[FromBody]
        public bool $enabled = false
    ) {
    }
}
