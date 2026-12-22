<?php
declare(strict_types=1);

// Compare sequential requests through PHP's local development server.
function startServer(int $port, string $bootstrap)
{
    if (!is_file($bootstrap)) {
        throw new RuntimeException("Cannot find $bootstrap");
    }
    $server = proc_open(
        [PHP_BINARY, '-d', 'opcache.enable_cli=1', '-S', "127.0.0.1:$port", __DIR__ . '/greeting.php'],
        [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
        $pipes,
        __DIR__,
        ['CICADA_BOOTSTRAP' => realpath($bootstrap)],
    );
    if (!is_resource($server)) {
        throw new RuntimeException('Cannot start the PHP server.');
    }
    register_shutdown_function(static function () use ($server) {
        proc_terminate($server);
        proc_close($server);
    });
    for ($i = 0; $i < 100; ++$i) {
        if (!proc_get_status($server)['running']) {
            break;
        }
        if (@fsockopen('127.0.0.1', $port)) {
            return;
        }
        usleep(10000);
    }
    throw new RuntimeException("Cannot start on port $port");
}

function batch(int $port, int $count): float
{
    $url = "http://127.0.0.1:$port/hello/Ivan";
    $context = stream_context_create(['http' => ['timeout' => 3, 'follow_location' => false]]);
    $start = hrtime(true);
    for ($i = 0; $i < $count; ++$i) {
        if (file_get_contents($url, false, $context) !== 'Hello Ivan'
            || !str_contains(http_get_last_response_headers()[0], ' 200 ')) {
            throw new RuntimeException("Unexpected response from $url");
        }
    }
    return (hrtime(true) - $start) / $count / 1000;
}

if ($argc !== 2) {
    exit("Pass the PHP 8.4 compatibility checkout's vendor/autoload.php path.\n");
}
startServer(8081, dirname(__DIR__) . '/Cicada.php');
startServer(8082, realpath($argv[1]) ?: $argv[1]);
$ports = ['Native' => 8081, 'Compatibility' => 8082];
foreach ($ports as $port) {
    batch($port, 100);
}
for ($round = 0; $round < 7; ++$round) {
    foreach ($ports as $label => $port) {
        $samples[$label][] = batch($port, 500);
    }
    $ports = array_reverse($ports, true);
}
foreach ($samples as $label => $times) {
    sort($times);
    printf("%s: %.1f us/request (median of 7 batches, range %.1f-%.1f)\n", $label, $times[3], $times[0], $times[6]);
}
