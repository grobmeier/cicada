<?php
declare(strict_types=1);

// The local harness selects a fixed fixture, never a path from the request.
$engine = $_SERVER['HTTP_X_APP'];
$job = $_SERVER['HTTP_X_JOB'];
if ($job === 'memory') {
    $rollup = file_get_contents('/proc/self/smaps_rollup');
    foreach (['Pss', 'Rss', 'Private_Clean', 'Private_Dirty'] as $name) {
        if (!preg_match("/^$name:\\s+(\\d+) kB/m", $rollup, $match)) {
            throw new RuntimeException("No $name reading");
        }
        $memory[$name] = (int) $match[1];
    }
    echo json_encode([getmypid(), $memory, PHP_VERSION, ini_get('opcache.enable')]);
    exit;
}
if ($_SERVER['HTTP_X_BATCH'] === 'probe') {
    // Separate memory-only requests keep instrumentation outside the timing loop.
    register_shutdown_function(static function () use ($engine, $job) {
        $peak = memory_get_peak_usage();
        file_put_contents('/tmp/peaks', "$engine $job $peak\n", FILE_APPEND | LOCK_EX);
    });
}
$count = match ($job) {
    'hello', 'json' => 1,
    'mixed', 'shared', 'distinct', 'missing' => 100,
    'large' => 1000,
};
header('Content-Type: ' . ($job === 'json' ? 'application/json' : 'text/plain; charset=UTF-8'));
header('X-Content-Type-Options: nosniff');
require match ($engine) {
    'plain' => __DIR__ . '/plain/app.php',
    'cicada' => __DIR__ . '/cicada/app.php',
    'automatic' => __DIR__ . '/automatic/app.php',
    'production' => __DIR__ . '/production/app.php',
    'flight' => __DIR__ . '/flight/app.php',
    'slim', 'cached' => __DIR__ . '/slim/app.php',
};
