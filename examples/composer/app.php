<?php
declare(strict_types=1);

use Cicada\Application;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

$app = new Application();

$app->before(function (Request $request): void {
    $request->attributes->set('greeting', 'Hello');
});

$app->after(function (Response $response): void {
    $response->headers->set('X-Greeting', 'Cicada');
});

$app->get('/hello/{name}', function (Request $request, string $name): Response {
    if ($name === 'anonymous') {
        throw new InvalidArgumentException('A name is required.');
    }
    $greeting = $request->attributes->get('greeting');
    return new Response("$greeting $name", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

$app->exception(fn(InvalidArgumentException $error) => new Response('Choose a name.', 422));
$app->exception(fn(Exception $error) => new Response('Request failed.', 500));

return $app;
