<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\RouteCache;

require __DIR__ . '/contracts.php';

function verify(bool $condition, string $test): void
{
    if (!$condition) {
        throw new RuntimeException($test);
    }
}

function cached(string $path, bool $readOnly = false): Application
{
    $app = new Application();
    $app->compile($path, $readOnly);
    return $app;
}

function loaded(Application $app): bool
{
    return (new ReflectionProperty($app, 'cache'))->getValue($app)->table !== null;
}

function expect(Application $app, string $target, string $body, int $status = 200): void
{
    $r = $app->handle(new Request('GET', $target));
    verify([$r->status, $r->body] === [$status, $body], "Incorrect response for $target");
}

$dir = $argv[1];
$path = "$dir/test.json";
if (isset($argv[2])) {
    $app = cached($argv[2], true);
    verify(loaded($app), 'The CLI index did not load.');
    $app->get('/hello/{name}', static fn($name) => "hello $name");
    $app->post('/only', static fn() => 'post');
    expect($app, '/hello/Ivan', 'hello Ivan');
    expect($app, '/only', 'Method Not Allowed', 405);
    verify(loaded($app), 'The CLI index did not match.');
    exit;
}

foreach ([false, true] as $warm) {
    $app = cached($path);
    verify(loaded($app) === $warm, 'Unexpected cache state.');
    checkContracts($app);
    verify(loaded($app) === $warm, 'The contract check used the wrong routing mode.');
}
verify(RouteCache::status($path) === 'valid', 'Missing data file.');
foreach (['first', 'second'] as $name) {
    $app = cached($path);
    $object = (object) ['value' => "private-$name"];
    $app->get('/hello/{name}', static fn($name) => "$object->value $name");
    $app->get('/hello/{name}/more', static fn($name) => $name);
    $app->get('/hello/only', static fn() => 'literal');
    expect($app, '/hello/only', 'literal');
    expect($app, '/hello/A%20B?x', "private-$name A B");
    expect($app, '/hello/0/more', '0');
    expect($app, '/hello/a%2fb', 'Bad Request', 400);
    verify(!str_contains(file_get_contents($path), 'private-'), 'Captured data leaked.');
}
$clone = clone $app;
$clone->get('/extra', static fn() => 'new');
expect($clone, '/extra', 'new');
expect($app, '/extra', 'Not Found', 404);
$old = file_get_contents($path);
$app = cached($path, true);
$app->get('/hello/{name}', static fn($name) => $name);
expect($app, '/hello/only', 'only');
expect($app, '/extra', 'Not Found', 404);
verify(file_get_contents($path) === $old, 'Read-only mode changed a stale cache.');
$app = cached($path);
$app->get('/hello/{name}', static fn($name) => $name);
$app->post('/hello/{other}', static fn($other) => $other);
expect($app, '/hello/only', 'only');
verify($app->handle(new Request('POST', '/hello/B'))->body === 'B', 'Method change failed.');
$app = cached($path);
$app->post('/hello/{other}', static fn($other) => "post $other");
$app->get('/hello/{name}', static fn($name) => "get $name");
expect($app, '/hello/only', 'get only');
try {
    $app->get('/hello/{duplicate}', static fn() => 'bad');
    throw new RuntimeException('Duplicate route accepted.');
} catch (InvalidArgumentException) {
}
try {
    $app->compile($path);
    throw new RuntimeException('Late compile accepted.');
} catch (LogicException) {
}
try {
    cached("$dir/automatic.php");
    throw new RuntimeException('Automatic PHP generation accepted.');
} catch (InvalidArgumentException) {
}

file_put_contents($path, substr(file_get_contents($path), 0, -4));
verify(RouteCache::status($path) === 'damaged', 'Corruption went undetected.');
$app = cached($path);
$app->get('/new', static fn() => 'ok');
expect($app, '/new', 'ok');
verify(RouteCache::status($path) === 'valid', 'Damaged index did not recover.');
$missing = "$dir/missing.json";
$app = cached($missing, true);
$app->get('/new', static fn() => 'ok');
expect($app, '/new', 'ok');
verify(!file_exists($missing), 'Read-only mode created a cache.');
echo "Cold, warm, binding, clone, stale and damaged cache checks passed\n";
