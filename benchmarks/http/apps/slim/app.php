<?php
declare(strict_types=1);
use Slim\Factory\AppFactory;
use Slim\Exception\HttpNotFoundException;

require __DIR__ . '/vendor/autoload.php';
$app = AppFactory::create();
if ($engine === 'cached') {
    $app->getRouteCollector()->setCacheFile("/tmp/cache/$job.php");
}
if ($job === 'hello') {
    $app->get('/hello/{name}', static function ($request, $response, $args) {
        $response->getBody()->write('Hello ' . $args['name']);
        return $response;
    });
} elseif ($job === 'json') {
    $app->post('/events/{source}', static function ($request, $response, $args) {
        $event = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $response->getBody()->write(json_encode(['source' => $args['source'], 'id' => $event['id']], JSON_THROW_ON_ERROR));
        return $response;
    });
} elseif ($job === 'mixed') {
    for ($i = 0; $i < 25; ++$i) {
        $base = "/api/c$i";
        $app->get($base, static function ($r, $s) use ($i) {
            $s->getBody()->write("list$i");
            return $s;
        });
        $app->get("$base/{id}", static function ($r, $s, $args) use ($i) {
            $s->getBody()->write("show$i:" . $args['id']);
            return $s;
        });
        $app->post("$base/{id}", static function ($r, $s, $args) use ($i) {
            $s->getBody()->write("save$i:" . $args['id']);
            return $s;
        });
        $app->get("$base/{id}/history", static function ($r, $s, $args) use ($i) {
            $s->getBody()->write("history$i:" . $args['id']);
            return $s;
        });
    }
} else {
    for ($i = 0; $i < $count; ++$i) {
        $path = $job === 'distinct' ? "/item$i/{id}" : "/api/projects/{id}/item$i";
        $app->get($path, static function ($request, $response, $args) use ($i) {
            $response->getBody()->write("item$i:" . $args['id']);
            return $response;
        });
    }
}
try {
    $app->run();
} catch (HttpNotFoundException) {
    http_response_code(404);
    echo 'Not Found';
}
