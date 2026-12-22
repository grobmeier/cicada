<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\Response;

require_once dirname(__DIR__) . '/Cicada.php';

function checkContracts(Application $app): void
{
    $calls = 0;
    $app->post('/only', static fn() => 'posted');
    $app->get('/docs/{id}', static function (string $id) use (&$calls) {
        ++$calls;
        return $id;
    });
    $app->post('/docs/new', static fn() => 'new');
    $app->query('HEAD', '/only', static fn() => new Response('explicit', 202));
    foreach (['PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $verb) {
        $app->query($verb, '/edit/{key}', static fn($key) => "$verb $key");
    }
    $app->get('/pair/{a}/{b}', static fn(Request $request, $b, Application $instance, $a) =>
        $app === $instance ? "$b $a $request->target" : 'wrong instance');
    $app->get('/skip/{a}/{b}', static fn(string $b = 'unused') => $b);
    $app->get('/default/{id}', static fn($id, $other = 'unused') => $other);
    $app->get('/nullable/{id}', static fn(?string $id) => $id);
    $app->get('/typed/{id}', static fn(int $id) => (string) $id);
    $app->get('/unknown/{id}', static fn($missing) => $missing);
    $app->get('/reference/{id}', static fn(&$id) => $id);
    $app->get('/variadic/{id}', static fn(...$id) => implode('', $id));

    $probe = static function (string $method, string $target, int $status, string $body, string $allow = '') use ($app) {
        $response = $app->handle(new Request($method, $target));
        if ([$response->status, $response->body, $response->allow] !== [$status, $body, $allow]) {
            throw new RuntimeException("Unexpected response for $method $target");
        }
    };
    foreach (['GET', 'POST', 'HEAD', 'OPTIONS', 'PUT', 'PATCH', 'DELETE'] as $method) {
        $probe($method, '/absent', 404, 'Not Found');
    }
    foreach (['POST', 'OPTIONS', 'DELETE'] as $method) {
        $probe($method, '/docs/42', 405, 'Method Not Allowed', 'GET, HEAD');
    }
    $probe('HEAD', '/docs/new', 405, 'Method Not Allowed', 'POST');
    if ($calls !== 0) {
        throw new RuntimeException('An unsupported method called a handler.');
    }
    $probe('HEAD', '/docs/001', 200, '001');
    if ($calls !== 1) {
        throw new RuntimeException('HEAD must call the GET handler once.');
    }
    $probe('HEAD', '/only', 202, 'explicit');
    $probe('GET', '/only', 405, 'Method Not Allowed', 'POST, HEAD');
    foreach (['PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $verb) {
        $probe($verb, '/edit/009', 200, "$verb 009");
    }
    $probe('HEAD', '/edit/009', 405, 'Method Not Allowed', 'PUT, PATCH, DELETE, OPTIONS');
    $probe('GET', '/pair/01/a%20b?q=3', 200, 'a b 01 /pair/01/a%20b?q=3');
    $probe('GET', '/skip/01/02', 200, '02');
    $probe('GET', '/nullable/0', 200, '0');
    foreach (['default', 'typed', 'unknown', 'reference', 'variadic'] as $invalid) {
        $probe('GET', "/$invalid/42", 500, 'Internal Server Error');
        $probe('GET', '/docs/ok', 200, 'ok');
    }
    echo "HTTP method and callback contracts passed\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    checkContracts(new Application());
}
