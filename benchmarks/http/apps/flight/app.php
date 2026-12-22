<?php
declare(strict_types=1);
use flight\Engine;

require __DIR__ . '/vendor/autoload.php';
$app = new Engine();
$router = $app->router();
if ($job === 'hello') {
    $router->get('/hello/@name', static function (string $name) {
        echo "Hello $name";
    });
} elseif ($job === 'json') {
    $router->post('/events/@source', static function (string $source) use ($app) {
        $app->json(['source' => $source, 'id' => $app->request()->data->id]);
    });
} elseif ($job === 'mixed') {
    for ($i = 0; $i < 25; ++$i) {
        $base = "/api/c$i";
        $router->get($base, static function () use ($i) { echo "list$i"; });
        $router->get("$base/@id", static function ($id) use ($i) { echo "show$i:$id"; });
        $router->post("$base/@id", static function ($id) use ($i) { echo "save$i:$id"; });
        $router->get("$base/@id/history", static function ($id) use ($i) { echo "history$i:$id"; });
    }
} else {
    for ($i = 0; $i < $count; ++$i) {
        $path = $job === 'distinct' ? "/item$i/@id" : "/api/projects/@id/item$i";
        $router->get($path, static function (string $id) use ($i) {
            echo "item$i:$id";
        });
    }
    $app->map('notFound', static function () use ($app) {
        $app->response()->status(404)->write('Not Found')->send();
    });
}
$app->start();
