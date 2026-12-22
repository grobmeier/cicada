<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\Response;

$core = $argv[1] ?? dirname(__DIR__) . '/Cicada.php';
require $core;
printf("# PHP %s sha256 %s\n", PHP_VERSION, hash_file('sha256', $core));
$app = new Application();
for ($i = 0; $i < 1000; ++$i) {
    $app->get("/api/{id}/item$i", static fn(string $id) => $id);
}
$app->post('/api/{id}', static fn(Request $request, $id) => new Response("$id:$request->body", 201));
$app->get('/fail', static fn() => throw new RuntimeException('private'));

function exercise(Application $app, int $i): void
{
    $id = (string) $i;
    $path = "/api/$id/item" . (intdiv($i, 10) % 1000);
    [$request, $status, $body, $allow] = match ($i % 10) {
        0 => [new Request('GET', '/fail'), 500, 'Internal Server Error', ''],
        2 => [new Request('POST', "/api/$id", "data$i"), 201, "$id:data$i", ''],
        3 => [new Request('POST', $path), 405, 'Method Not Allowed', 'GET, HEAD'],
        4 => [new Request('GET', "/api/$id/unknown"), 404, 'Not Found', ''],
        5 => [new Request('GET', '/api/%2F'), 400, 'Bad Request', ''],
        default => [new Request('GET', "$path?q=$id"), 200, $id, ''],
    };
    $response = $app->handle($request);
    if ($response->status !== $status || $response->body !== $body || $response->allow !== $allow) {
        throw new RuntimeException("Unexpected response at request $i");
    }
    if ($i % 1000 === 1) {
        $ref = WeakReference::create($request);
        unset($request);
        if ($ref->get() !== null) {
            throw new RuntimeException("Retained request at $i");
        }
    }
}

// Expected handler exceptions should not flood the normal log.
ini_set('error_log', '/dev/null');
echo "completed,live_bytes,allocated_bytes,peak_bytes\n";
for ($i = 0; $i < 1010000; ++$i) {
    exercise($app, $i);
    $done = $i + 1 - 10000;
    if ($done >= 0 && $done % 50000 === 0) {
        $live = memory_get_usage();
        $initial ??= $live;
        printf("%d,%d,%d,%d\n", $done, $live, memory_get_usage(true), memory_get_peak_usage());
        if ($live > $initial + 65536) {
            throw new RuntimeException("Live allocation grew by more than 64 KiB after warm-up");
        }
    }
}
