<?php

declare(strict_types=1);

// php benchmarks/hello-world.php [--opcache]
$opcache = in_array("--opcache", $argv, true);
$socket = stream_socket_server("tcp://127.0.0.1:0");
$address = stream_socket_get_name($socket, false);
fclose($socket);

$command = [PHP_BINARY];
if ($opcache && !extension_loaded("Zend OPcache")) {
    array_push($command, "-d", "zend_extension=opcache");
}
array_push($command, "-d", "opcache.enable_cli=" . (int) $opcache, "-d", "opcache.file_update_protection=0",
    "-S", $address, "-t", __DIR__ . "/Fixtures/HelloWorld");

$server = proc_open($command, [0 => ["pipe", "r"], 1 => ["null"], 2 => ["null"]], $pipes);
if (!is_resource($server)) {
    throw new RuntimeException("Could not launch the PHP server.");
}

function percentile(array $samples, float $p): float
{
    sort($samples, SORT_NUMERIC);
    return $samples[(int) ceil(count($samples) * $p) - 1];
}

try {
    for ($i = 0; $i < 100; ++$i) {
        $ready = @stream_socket_client("tcp://{$address}", timeout: 0.1);
        if ($ready !== false) {
            fclose($ready);
            break;
        }
        usleep(20000);
    }
    if (!$ready || !proc_get_status($server)["running"]) {
        throw new RuntimeException("PHP server failed to start.");
    }

    $client = curl_init();
    curl_setopt_array($client, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_PROXY => "",
        CURLOPT_TIMEOUT => 5,
        CURLOPT_HTTPHEADER => ["Connection: close"],
    ]);
    $get = static function (string $page) use ($client, $address): string {
        curl_setopt($client, CURLOPT_URL, "http://{$address}/{$page}/");
        $body = curl_exec($client);
        if ($body === false || curl_getinfo($client, CURLINFO_RESPONSE_CODE) !== 200) {
            throw new RuntimeException("Unexpected HTTP response for {$page}: " . curl_error($client) . substr((string) $body, 0, 250));
        }
        return $body;
    };

    // Alternate order, one connection per request. Warm up both endpoints before sampling.
    $times = [];
    for ($i = -30; $i < 500; ++$i) {
        foreach ($i % 2 ? ["plain", "atom"] : ["atom", "plain"] as $page) {
            $start = hrtime(true);
            $body = $get($page);
            $elapsed = (hrtime(true) - $start) / 1000;
            if ($body !== "Hello world") {
                throw new RuntimeException("Unexpected body for {$page}: " . substr($body, 0, 250));
            }
            if ($i >= 0) {
                $times[$page][] = $elapsed;
            }
        }
    }

    $profile = [];
    for ($i = -2; $i < 31; ++$i) {
        $sample = json_decode($get("profile"), true, flags: JSON_THROW_ON_ERROR);
        if ($sample["opcache"] !== $opcache) {
            throw new RuntimeException("Server OPcache state does not match the requested configuration.");
        }
        if ($i >= 0) {
            foreach (["autoload", "initialize", "first", "warm"] as $key) {
                $profile[$key][] = $sample[$key];
            }
        }
    }

    printf("PHP %s, OPcache %s, microseconds\n", PHP_VERSION, $opcache ? "on" : "off");
    foreach (["plain", "atom"] as $page) {
        printf("HTTP %s (500 requests): median %.1f p95 %.1f\n", $page,
            percentile($times[$page], .5), percentile($times[$page], .95));
    }
    foreach ($profile as $key => $samples) {
        printf("%s (31 samples): median %.1f\n", $key, percentile($samples, .5));
    }
} finally {
    proc_terminate($server);
    fclose($pipes[0]);
    proc_close($server);
}
