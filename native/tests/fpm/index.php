<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;

// Private benchmark fixture. All cases share the same nginx and FPM pool.
$case = $_SERVER['HTTP_X_CASE'];
$count = (int) $_SERVER['HTTP_X_ROUTES'];
if (!in_array($count, [1, 100, 1000], true)) {
    http_response_code(400);
    exit;
}
if ($case === 'plain') {
    $id = explode('/', $_SERVER['REQUEST_URI'])[3];
    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Peak: ' . memory_get_peak_usage());
    echo "ok $id";
    exit;
}
require match ($case) {
    'before' => '/tmp/before.php',
    'after' => '/tmp/after.php',
};
$app = new Application();
for ($i = 0; $i < $count; ++$i) {
    $app->get("/api/projects/{id}/item$i", static fn(string $id) => "ok $id");
}
$response = $app->handle(Request::fromGlobals());
header('X-Peak: ' . memory_get_peak_usage());
$response->send(false);
