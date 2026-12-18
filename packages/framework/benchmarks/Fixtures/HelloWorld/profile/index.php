<?php

declare(strict_types=1);

use Atom\Http\Request;

// Separate diagnostic request so instrumentation does not affect the HTTP comparison.
$start = hrtime(true);
require dirname(__DIR__, 4) . "/vendor/autoload.php";
$loaded = hrtime(true);
$app = require dirname(__DIR__) . "/app.php";
$app->initialize();
$initialized = hrtime(true);
$response = $app->handle(new Request("GET", "/"));
$first = hrtime(true);
if ($response->getStatus() !== 200 || $response->getContent() !== "Hello world") {
    throw new RuntimeException("Unexpected first response.");
}

$startWarm = hrtime(true);
for ($i = 0; $i < 100; ++$i) {
    $response = $app->handle(new Request("GET", "/"));
}
$end = hrtime(true);
if ($response->getStatus() !== 200 || $response->getContent() !== "Hello world") {
    throw new RuntimeException("Unexpected repeated response.");
}

echo json_encode([
    "opcache" => function_exists("opcache_get_status") && opcache_get_status(false) !== false,
    "autoload" => ($loaded - $start) / 1000,
    "initialize" => ($initialized - $loaded) / 1000,
    "first" => ($first - $initialized) / 1000,
    "warm" => ($end - $startWarm) / 100000,
], JSON_THROW_ON_ERROR);
