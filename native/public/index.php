<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;
use Cicada\Response;

require dirname(__DIR__) . '/Cicada.php';

$app = new Application();
$app->get('/', fn() => 'Cicada');
$app->get('/hello/{name}', fn(string $name) => "Hello $name");

$app->post('/events/{source}', function (Request $request, string $source): Response {
    $type = trim(explode(';', $request->contentType, 2)[0]);
    if (strcasecmp($type, 'application/json') !== 0) {
        return new Response('Expected JSON', 415);
    }
    try {
        $event = json_decode($request->body, false, 32, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        return new Response('Invalid JSON', 400);
    }
    if (!is_string($event->id ?? null) || $event->id === '') {
        return new Response('Expected an event ID', 422);
    }
    return Response::json(['source' => $source, 'id' => $event->id]);
});

$app->run();
