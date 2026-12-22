<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\PhpTemplates;
use Cicada\Request;
use Cicada\Response;
use Cicada\TemplateRenderer;

require dirname(__DIR__) . '/Cicada.php';

function greeting(TemplateRenderer $templates): Application
{
    $app = new Application();
    $app->get('/hello/{name}', fn(string $name) =>
        $templates->render('hello', ['name' => $name])
    );
    return $app;
}

function expect(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException($label);
    }
}

$alternate = new class implements TemplateRenderer {
    public function render(string $name, array $data = []): Response
    {
        return Response::html($name . ' ' . htmlspecialchars($data['name']));
    }
};
$request = new Request('GET', '/hello/Ivan');
expect(greeting($alternate)->handle($request)->body === 'hello Ivan', 'alternate renderer');
expect(!class_exists(PhpTemplates::class, false), 'alternate renderer loaded the native engine');

require dirname(__DIR__) . '/CicadaTemplate.php';
$templates = new PhpTemplates(dirname(__DIR__) . '/examples/views');
$app = greeting($templates);
expect(str_contains($app->handle($request)->body, '<h1>Hello Ivan</h1>'), 'greeting');
$html = $templates->render('hello', ['name' => '<a "b"> & ' . "'", 'e' => 'untrusted', 'file' => 'untrusted']);
expect(str_contains($html->body, '&lt;a &quot;b&quot;&gt; &amp; &#039;'), 'HTML escaping');

$root = $argv[1] ?? throw new RuntimeException('Run tests/run.sh to create the fixture directory.');
expect(mkdir("$root/views"), 'expected a new fixture directory');
file_put_contents("$root/views/static.php", 'OK');
file_put_contents("$root/views/broken.php", 'partial<?php throw new RuntimeException("private");');
file_put_contents("$root/views/nested.php", 'partial<?php ob_start(); echo "more";');
expect(symlink("$root/public/index.php", "$root/views/link.php"), 'create external symlink');
$fixtures = new PhpTemplates($root);
expect($fixtures->render('views/static')->body === 'OK', 'nested template without data');
$views = new PhpTemplates("$root/views");
foreach (['', '../outside', '/outside', 'views//static', 'static.php', 'foo\\bar', "a\0b"] as $name) {
    try {
        $views->render($name);
        throw new RuntimeException('Invalid name accepted');
    } catch (InvalidArgumentException) {
    }
}
foreach (['missing', 'link', 'broken', 'nested'] as $name) {
    $app->get("/$name", fn() => $views->render($name));
    ob_start();
    $level = ob_get_level();
    $response = $app->handle(new Request('GET', "/$name"));
    expect(ob_get_level() === $level && ob_get_clean() === '', "leaked output from $name");
    expect($response->status === 500 && $response->body === 'Internal Server Error', "failure for $name");
}
expect($views->render('static')->body === 'OK', 'recovery after failure');
expect(spl_autoload_functions() === [], 'unexpected autoloader');
echo "Template checks passed\n";
