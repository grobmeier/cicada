<?php
declare(strict_types=1);
use Cicada\Application;
use Cicada\Request;
use Cicada\Response;

require __DIR__ . '/Cicada.php';
$app = new Application();
$app->compile("/tmp/auto/$job.json", readOnly: false);
if ($job === 'hello') {
    $app->get('/hello/{name}', static fn(string $name) => "Hello $name");
} elseif ($job === 'json') {
    $app->post('/events/{source}', static function (Request $request, string $source) {
        $event = json_decode($request->body, true, 512, JSON_THROW_ON_ERROR);
        return Response::json(['source' => $source, 'id' => $event['id']]);
    });
} elseif ($job === 'mixed') {
    for ($i = 0; $i < 25; ++$i) {
        $base = "/api/c$i";
        $app->get($base, static fn() => "list$i");
        $app->get("$base/{id}", static fn($id) => "show$i:$id");
        $app->post("$base/{id}", static fn($id) => "save$i:$id");
        $app->get("$base/{id}/history", static fn($id) => "history$i:$id");
    }
} else {
    for ($i = 0; $i < $count; ++$i) {
        $path = $job === 'distinct' ? "/item$i/{id}" : "/api/projects/{id}/item$i";
        $app->get($path, static fn(string $id) => "item$i:$id");
    }
}
$app->run();
