<?php

declare(strict_types=1);

namespace Atom\Benchmarks;

use Atom\Http\RequestIdMiddleware;
use Atom\Router\Attributes\{ApiController, Controller, Delete, Get, HttpRoute, Patch, Post};
use Atom\Router\{Route, RouteEntry, Router};
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use RuntimeException;

require dirname(__DIR__) . "/vendor/autoload.php";

// Run with php benchmarks/controller-registration.php or add -d zend_extension=opcache -d opcache.enable_cli=1.
#[ApiController("/items", middleware: RequestIdMiddleware::class)]
final class ItemsController
{
    #[Get("/", title: "List items")]
    public function index(): void {}

    #[Get("/{id}", title: "Show item")]
    public function show(): void {}

    #[Post("/", title: "Create item")]
    public function create(): void {}

    #[Patch("/{id}", title: "Update item")]
    public function update(): void {}

    #[Delete("/{id}", title: "Delete item")]
    public function delete(): void {}

    public function helper(): void {}
}

// Isolate the discovery part of Route::attachController without allocating route entries.
function discover(bool $instantiate): void
{
    $class = new ReflectionClass(ItemsController::class);
    $attributes = $class->getAttributes(Controller::class, ReflectionAttribute::IS_INSTANCEOF);
    if ($instantiate) {
        $attributes[0]->newInstance();
    }
    foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        foreach ($method->getAttributes(HttpRoute::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
            if ($instantiate) {
                $attribute->newInstance();
            }
        }
    }
}

// Optimistic cache baseline. Keep path joining, options and route construction in the timed loop.
function registerPrepared(string $prefix, Controller $options, array $actions): void
{
    $router = Route::group($prefix);
    foreach ($actions as $method => $route) {
        $entry = RouteEntry::create(
            $route->method,
            Router::joinPaths($options->path, $route->path),
            [ItemsController::class, $method]
        );
        if ($options instanceof ApiController) {
            $entry->api();
        }
        foreach ([...$options->middlewares, ...$route->middlewares] as $middleware) {
            $entry->middleware($middleware);
        }
        if ($route->name !== null) $entry->name($route->name);
        if ($route->title !== null) $entry->title($route->title);
        if ($route->description !== null) $entry->description($route->description);
        $router->add($entry);
    }
}

$options = new ApiController("/items", middleware: RequestIdMiddleware::class);
$actions = [
    "index" => new Get("/", title: "List items"),
    "show" => new Get("/{id}", title: "Show item"),
    "create" => new Post("/", title: "Create item"),
    "update" => new Patch("/{id}", title: "Update item"),
    "delete" => new Delete("/{id}", title: "Delete item"),
];

$cases = [
    "attach" => static fn(string $prefix) => Route::attachTo($prefix, ItemsController::class),
    "prepared" => static fn(string $prefix) => registerPrepared($prefix, $options, $actions),
    "lookup" => static fn(string $prefix) => discover(false),
    "discovery" => static fn(string $prefix) => discover(true),
];

function measureBatch(callable $case, array $prefixes, int $repeats, bool $register): float
{
    // Router and RouteEntry reference each other. Collect cycles outside the timed region.
    gc_collect_cycles();
    $start = hrtime(true);
    for ($i = 0; $i < $repeats; ++$i) {
        if ($register) Route::setRouter(new Router());
        foreach ($prefixes as $prefix) {
            $case($prefix);
        }
        if ($register) Route::clearRouter();
    }
    return (hrtime(true) - $start) / $repeats / 1000;
}

function median(array $values): float
{
    sort($values);
    return $values[intdiv(count($values), 2)];
}

printf("PHP %s, OPcache %s, microseconds per batch, 31 samples\n", PHP_VERSION,
    function_exists("opcache_get_status") && opcache_get_status(false) ? "on" : "off");

// Repeat a single warm controller under distinct prefixes. No autoload, dispatch or cache file I/O.
gc_disable();
foreach ([1, 20, 200] as $count) {
    $prefixes = array_map(static fn(int $i) => "/group{$i}", range(1, $count));
    foreach (["attach", "prepared"] as $name) {
        Route::setRouter($router = new Router());
        foreach ($prefixes as $prefix) {
            $cases[$name]($prefix);
        }
        if (iterator_count($router->routes()) !== 5 * $count) {
            throw new RuntimeException("Unexpected route count.");
        }
        $graphs[$name] = serialize($router);
        Route::clearRouter();
        unset($router);
    }
    if ($graphs["attach"] !== $graphs["prepared"]) {
        throw new RuntimeException("Route graphs differ.");
    }
    unset($graphs);

    $samples = [];
    $repeats = intdiv(400, $count);
    for ($i = -3; $i < 31; ++$i) {
        foreach ($cases as $name => $case) {
            $run[$name] = measureBatch($case, $prefixes, $repeats, $name === "attach" || $name === "prepared");
        }
        $run["delta"] = $run["attach"] - $run["prepared"];
        if ($i >= 0) {
            foreach ($run as $name => $time) {
                $samples[$name][] = $time;
            }
        }
        $cases = array_reverse($cases, true);
    }
    printf("%4d routes", 5 * $count);
    foreach (["attach", "prepared", "delta", "lookup", "discovery"] as $name) {
        printf(" %s=%.2f", $name, median($samples[$name]));
    }
    echo PHP_EOL;
}
