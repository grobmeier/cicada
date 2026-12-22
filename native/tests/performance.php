<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\Response;

$core = $argv[1] ?? dirname(__DIR__) . '/Cicada.php';
require $core;

function routes(string $shape, int $count): Application
{
    $app = new Application();
    for ($i = 0; $i < $count; ++$i) {
        switch ($shape) {
            case 'static':
                $app->get("/health/$i", static fn() => 'ok');
                break;
            case 'distinct':
                $app->get("/item$i/{id}", static fn(string $id) => "ok $id");
                break;
            default:
                $app->get("/api/projects/{id}/item$i", static fn(string $id) => "ok $id");
        }
    }
    return $app;
}

function verify(Response $response, string $shape): void
{
    $expected = match ($shape) {
        'static' => [200, 'ok'],
        'miss' => [404, 'Not Found'],
        default => [200, 'ok 42'],
    };
    if ([$response->status, $response->body] !== $expected) {
        throw new RuntimeException("Unexpected response for $shape");
    }
}

function trial(string $shape, int $count): array
{
    $last = $count - 1;
    $request = new Request('GET', match ($shape) {
        'static' => "/health/$last",
        'distinct' => "/item$last/42",
        'miss' => '/api/projects/42/unknown',
        default => "/api/projects/42/item$last",
    });
    $n = min(3000, max(30, intdiv(15000, $count)));
    $samples = [];
    // Discard the first batch. Keep verification and teardown outside the split timers.
    for ($round = 0; $round < 8; ++$round) {
        $build = $first = 0;
        for ($i = 0; $i < $n; ++$i) {
            $start = hrtime(true);
            $app = routes($shape, $count);
            $ready = hrtime(true);
            $response = $app->handle($request);
            $first += hrtime(true) - $ready;
            $build += $ready - $start;
            verify($response, $shape);
            unset($app, $response);
        }

        $app = routes($shape, $count);
        verify($app->handle($request), $shape);
        $start = hrtime(true);
        for ($i = 0; $i < 10000; ++$i) {
            $response = $app->handle($request);
        }
        $warm = hrtime(true) - $start;
        verify($response, $shape);

        $start = hrtime(true);
        for ($i = 0; $i < $n; ++$i) {
            $response = routes($shape, $count)->handle($request);
        }
        $total = hrtime(true) - $start;
        verify($response, $shape);
        if ($round > 0) {
            $samples[] = [$build / $n, $first / $n, $warm / 10000, $total / $n];
        }
    }
    return $samples;
}

printf("# PHP %s sha256 %s\n", PHP_VERSION, hash_file('sha256', $core));
echo "shape,routes,batch,register_ns,first_ns,reuse_ns,build_dispatch_destroy_ns\n";
foreach (['shared', 'distinct', 'static', 'miss'] as $shape) {
    foreach ([1, 10, 100, 1000] as $count) {
        foreach (trial($shape, $count) as $round => $times) {
            printf("%s,%d,%d,%.1f,%.1f,%.1f,%.1f\n", $shape, $count, $round + 1, ...$times);
        }
    }
}
