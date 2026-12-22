<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\PhpTemplates;
use Cicada\TemplateRenderer;

require dirname(__DIR__) . '/Cicada.php';
require dirname(__DIR__) . '/CicadaTemplate.php';

function registerGreeting(Application $app, TemplateRenderer $templates): void
{
    $app->get('/hello/{name}', fn(string $name) =>
        $templates->render('hello', ['name' => $name])
    );
}

$app = new Application();
registerGreeting($app, new PhpTemplates(__DIR__ . '/views'));
$app->run();
