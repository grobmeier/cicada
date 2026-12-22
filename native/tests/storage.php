<?php
declare(strict_types=1);

use Cicada\Application;

$core = $argv[1] ?? dirname(__DIR__) . '/Cicada.php';
require $core;
printf("# PHP %s sha256 %s\n", PHP_VERSION, hash_file('sha256', $core));
echo "shape,count,incremental_bytes\n";

// Allocate one callback outside the measurement to isolate the route table.
$callback = static fn() => 'ok';
foreach (['static', 'shared', 'distinct', 'mixed', 'post'] as $shape) {
    foreach ([100, 1000] as $count) {
        $app = new Application();
        $start = memory_get_usage();
        for ($i = 0; $i < $count; ++$i) {
            switch ($shape) {
                case 'static':
                    $app->get("/health/$i", $callback);
                    break;
                case 'shared':
                    $app->get("/api/projects/{id}/item$i", $callback);
                    break;
                case 'distinct':
                    $app->get("/item$i/{id}", $callback);
                    break;
                case 'post':
                    $app->post("/api/projects/{id}/item$i", $callback);
                    break;
                case 'mixed':
                    $base = '/api/c' . intdiv($i, 4);
                    match ($i % 4) {
                        0 => $app->get($base, $callback),
                        1 => $app->get("$base/{id}", $callback),
                        2 => $app->post("$base/{id}", $callback),
                        3 => $app->get("$base/{id}/history", $callback),
                    };
                    unset($base);
            }
        }
        printf("%s,%d,%d\n", $shape, $count, memory_get_usage() - $start);
        unset($app);
    }
}
