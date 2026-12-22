<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\Response;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\JsonResponse;

// Supply the compatibility checkout's autoloader to measure it in a separate process.
$native = !isset($argv[1]);
require $native ? dirname(__DIR__) . '/Cicada.php' : $argv[1];

function measure(Closure $operation, int $iterations): float
{
    for ($i = 0; $i < 100; ++$i) {
        $operation();
    }
    $samples = [];
    for ($round = 0; $round < 7; ++$round) {
        gc_collect_cycles();
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; ++$i) {
            $operation();
        }
        $samples[] = (hrtime(true) - $start) / $iterations / 1000;
    }
    sort($samples);
    return $samples[3];
}

function exercise(string $label, Closure $build, object $request, string $expected, int $iterations): void
{
    global $native;
    $app = $build();
    $verify = static function ($response) use ($native, $expected) {
        $status = $native ? $response->status : $response->getStatusCode();
        $body = $native ? $response->body : $response->getContent();
        if ($status !== 200 || $body !== $expected) {
            throw new RuntimeException("Unexpected response: $status $body");
        }
    };
    $verify($app->handle($request));
    $verify($build()->handle($request));
    $warm = measure(static fn() => $app->handle($request), $iterations);
    $first = measure(static fn() => $build()->handle($request), $iterations);
    printf("%-22s %10.3f %10.3f\n", $label, $warm, $first);
}

printf("%s PHP %s, median microseconds per operation\n", $native ? 'Native' : 'Compatibility', PHP_VERSION);
printf("%-22s %10s %10s\n", 'Case', 'Reuse', 'Build+run');
$request = $native ? new Request('GET', '/hello/Ivan') : SymfonyRequest::create('/hello/Ivan');
foreach ([1, 100] as $count) {
    $build = static function () use ($count) {
        $app = new Application();
        $hello = static fn(string $name) => "Hello $name";
        for ($i = 1; $i < $count; ++$i) {
            $app->get("/other$i/{name}", $hello);
        }
        $app->get('/hello/{name}', $hello);
        return $app;
    };
    exercise("Greeting ($count)", $build, $request, 'Hello Ivan', $count === 1 ? 5000 : 500);
}

$payload = '{"id":"123"}';
$request = $native
    ? new Request('POST', '/events/test', $payload, 'application/json')
    : SymfonyRequest::create('/events/test', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $payload);
$build = static function () use ($native) {
    $app = new Application();
    $app->post('/events/{source}', $native
        ? static function (Request $request, string $source) {
            $event = json_decode($request->body, false, 32, JSON_THROW_ON_ERROR);
            return Response::json(['source' => $source, 'id' => $event->id]);
        }
        : static function (SymfonyRequest $request, string $source) {
            $event = json_decode($request->getContent(), false, 32, JSON_THROW_ON_ERROR);
            return new JsonResponse(['source' => $source, 'id' => $event->id]);
        }
    );
    return $app;
};
exercise('JSON event (1)', $build, $request, '{"source":"test","id":"123"}', 5000);
