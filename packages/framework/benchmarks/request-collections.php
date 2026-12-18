<?php

declare(strict_types=1);

use Atom\Http\Request;

// php benchmarks/request-collections.php [iterations per sample] [samples]
// Use -d auto_prepend_file=... to benchmark an alternate Atom\Http\Request in isolation.
require dirname(__DIR__) . "/vendor/autoload.php";

$iterations = max(1, (int) ($argv[1] ?? 5000));
$samples = max(1, (int) ($argv[2] ?? 9));
$app = require __DIR__ . "/Fixtures/HelloWorld/app.php";
$server = [
    "REQUEST_METHOD" => "GET", "REQUEST_URI" => "/", "SCRIPT_NAME" => "/index.php",
    "REMOTE_ADDR" => "127.0.0.1", "SERVER_PORT" => 80, "HTTP_HOST" => "localhost",
    "HTTP_USER_AGENT" => "Atom benchmark", "HTTP_ACCEPT" => "text/html",
    "HTTP_ACCEPT_LANGUAGE" => "en-US", "HTTP_ACCEPT_ENCODING" => "gzip, deflate",
];
$browser = $server + ["HTTP_COOKIE" => "session=abc123; theme=dark; locale=en%2DGB; cart=42"];
$upload = ["photo" => [
    "name" => "photo.jpg", "tmp_name" => "/tmp/php123", "size" => 12345,
    "type" => "image/jpeg", "error" => UPLOAD_ERR_OK,
]];

// Return the request for the retained-memory sample. Include the same result checks in every timed run.
$cases = [
    "Empty GET" => static fn() => new Request("GET", "/"),
    "GET with headers" => static fn() => new Request("GET", "/", serverParams: $server),
    "Cookies unused" => static fn() => new Request("GET", "/", serverParams: $browser),
    "Cookies read" => static function () use ($browser) {
        $r = new Request("GET", "/", serverParams: $browser);
        if ($r->cookies()->string("locale") !== "en-GB") {
            throw new RuntimeException("Invalid cookie");
        }
        return $r;
    },
    "JSON POST" => static function () use ($server) {
        $r = new Request("POST", "/", body: '{"id":42}', serverParams: [
            "REQUEST_METHOD" => "POST", "CONTENT_TYPE" => "application/json",
        ] + $server);
        if ($r->post()->int("id") !== 42) {
            throw new RuntimeException("Invalid body");
        }
        return $r;
    },
    "Request ID copy" => static fn() => (new Request("GET", "/", serverParams: $browser))
        ->withHeader("X-Request-Id", "benchmark"),
    "All six + upload" => static function () use ($browser, $upload) {
        $r = new Request("POST", "/", ["page" => 1], ["id" => 42],
            serverParams: ["REQUEST_METHOD" => "POST"] + $browser, files: $upload);
        if ($r->query()->int("page") !== 1 || $r->post()->int("id") !== 42
            || $r->server()->int("SERVER_PORT") !== 80 || $r->headers()->get("Host") !== "localhost"
            || $r->cookies()->string("theme") !== "dark" || $r->files()->file("photo")?->size !== 12345) {
            throw new RuntimeException("Unexpected collection values");
        }
        return $r;
    },
];
foreach (["Hello World" => $server, "Hello + cookies" => $browser] as $label => $params) {
    $cases[$label] = static function () use ($app, $params) {
        $r = new Request("GET", "/", serverParams: $params);
        if ($app->handle($r)->getContent() !== "Hello world") {
            throw new RuntimeException("Unexpected response");
        }
        return $r;
    };
}

printf("PHP %s | OPcache %s | %d x %d | %s\n", PHP_VERSION,
    function_exists("opcache_get_status") && opcache_get_status(false) ? "on" : "off",
    $iterations, $samples, (new ReflectionClass(Request::class))->getFileName());
foreach ($cases as $name => $run) {
    for ($i = 0; $i < 200; ++$i) {
        $run();
    }
    // Preallocate the holder and exclude shared input arrays and PHP allocator slack.
    $held = array_fill(0, 256, null);
    gc_collect_cycles();
    $before = memory_get_usage();
    for ($i = 0; $i < 256; ++$i) {
        $held[$i] = $run();
    }
    gc_collect_cycles();
    $bytes = (memory_get_usage() - $before) / count($held);
    unset($held);
    gc_collect_cycles();

    $times = [];
    for ($sample = 0; $sample < $samples; ++$sample) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            $run();
        }
        $times[] = (hrtime(true) - $start) / $iterations / 1000;
    }
    sort($times);
    printf("%-20s %9.3f us %6.0f B\n", $name, $times[intdiv($samples, 2)], $bytes);
}
