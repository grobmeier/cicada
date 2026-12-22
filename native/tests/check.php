<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\Response;

require dirname(__DIR__) . '/Cicada.php';

$count = 0;
function check(mixed $actual, mixed $expected, string $test): void
{
    global $count;
    if ($actual !== $expected) {
        throw new RuntimeException("$test: " . var_export($actual, true));
    }
    ++$count;
}

check(spl_autoload_functions(), [], 'no autoloader');
check(count(get_included_files()), 2, 'only test and framework');
$app = new Application();
$app->get('/hello/{name}', fn(string $name) => "Hello $name");
$app->post('/hello/{other}', fn($other) => Response::json(['name' => $other], 201));
$app->get('/hello/all', fn() => 'all');
$app->get('/a.b', fn() => 'dot');
$app->get('/{lang}/page/{id}', function ($id, Request $r, $lang, Application $instance) use ($app) {
    return $instance === $app ? "$lang:$id:$r->target" : 'wrong app';
});
$app->get('/fr/{section}/42', fn($section) => "specific:$section");
$app->get('/error', fn() => throw new Error('private text'));
$app->get('/exception', fn() => throw new RuntimeException('private text'));
$app->get('/wrong', fn() => []);
$app->query('HEAD', '/head', fn() => new Response('', 204));

foreach ([
    ['GET', '/hello/Ivan', 200, 'Hello Ivan'],
    ['GET', '/hello/Anna%20M?name=Eve', 200, 'Hello Anna M'],
    ['GET', '/hello/a+b', 200, 'Hello a+b'],
    ['GET', '/hello/all', 200, 'all'],
    ['GET', '/hello/', 404, 'Not Found'],
    ['GET', '/hello/a/b', 404, 'Not Found'],
    ['POST', '/hello/one', 201, '{"name":"one"}'],
    ['HEAD', '/head', 204, ''],
    ['GET', '/a.b', 200, 'dot'],
    ['GET', '/axb', 404, 'Not Found'],
    ['GET', '/fr/page/42', 200, 'specific:page'],
    ['GET', '/fr/page/43', 200, 'fr:43:/fr/page/43'],
    ['GET', '/de/page/42', 200, 'de:42:/de/page/42'],
    ['GET', '/error', 500, 'Internal Server Error'],
    ['GET', '/exception', 500, 'Internal Server Error'],
    ['GET', '/wrong', 500, 'Internal Server Error'],
    ['GET', '/hello/Ada', 200, 'Hello Ada'],
] as [$method, $path, $status, $body]) {
    $response = $app->handle(new Request($method, $path));
    check([$response->status, $response->body], [$status, $body], "$method $path");
}
foreach (['', 'foo', '/a/%', '/a/%GG', '/a/%2F', '/a/%5c', '/a/%00', '/a/..', '/%2e/x'] as $path) {
    check($app->handle(new Request('GET', $path))->status, 400, "bad path $path");
}
check($app->handle(new Request('PUT', '/hello/a'))->allow, 'GET, POST, HEAD', 'allowed methods');
check($app->handle(new Request('GET', '/' . str_repeat('x', 8192)))->status, 414, 'target limit');
check($app->handle(new Request('POST', '/hello/x', str_repeat('x', Request::MAX_BODY)))->status, 201, 'body boundary');
check($app->handle(new Request('POST', '/hello/x', str_repeat('x', Request::MAX_BODY + 1)))->status, 413, 'body limit');
foreach (['/hello/{duplicate}', '/{a}/{a}', '/x/{', '/abc?x', 'abc', '/{foo-bar}'] as $pattern) {
    try {
        $app->get($pattern, fn() => '');
        throw new RuntimeException("Accepted $pattern");
    } catch (InvalidArgumentException) {
        ++$count;
    }
}
try {
    new Response('', 405, allow: "GET\r\nX: test");
    throw new RuntimeException('Accepted a line break in Allow');
} catch (InvalidArgumentException) {
    ++$count;
}
// Reserve literal paths across methods, regardless of registration order.
foreach ([true, false] as $literalFirst) {
    $app = new Application();
    $register = [
        static fn() => $app->post('/users/me', static fn() => 'self'),
        static fn() => $app->get('/users/{id}', static fn($id) => $id),
    ];
    foreach ($literalFirst ? $register : array_reverse($register) as $add) {
        $add();
    }
    $wrong = $app->handle(new Request('GET', '/users/me'));
    check([$wrong->status, $wrong->allow], [405, 'POST'], 'literal method takes precedence');
    check($app->handle(new Request('POST', '/users/me'))->body, 'self', 'literal');
    check($app->handle(new Request('HEAD', '/users/0'))->body, '0', 'GET fallback before HEAD send');
    check($app->handle(new Request('PUT', '/absent'))->status, 404, 'unknown path');
}

$app->query('HEAD', '/users/{key}', static fn($key) => new Response("explicit $key", 202));
check($app->handle(new Request('HEAD', '/users/1'))->status, 202, 'explicit HEAD');
check($app->handle(new Request('PUT', '/users/1'))->allow, 'GET, HEAD', 'HEAD appears once');
$app->get('/pair/{a}/{b}', static fn($b, $a) => "$b:$a");
check($app->handle(new Request('GET', '/pair/01/02'))->body, '02:01', 'binding order');
$app->get('/default', static fn($unused = 'fallback') => $unused);
$app->get('/typed/{id}', static fn(int $id) => (string) $id);
$app->get('/missing', static fn($unknown) => $unknown);
foreach (['/default', '/typed/42', '/missing'] as $path) {
    check($app->handle(new Request('GET', $path))->status, 500, "unsupported argument $path");
    check($app->handle(new Request('GET', '/users/42'))->body, '42', 'recovery');
}
echo "$count isolated checks passed\n";
