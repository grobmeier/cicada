<?php
declare(strict_types=1);

use Cicada\Application;

require dirname(__DIR__) . '/Cicada.php';

$app = new Application();
$app->compile(dirname(__DIR__) . '/.cicada/example.json');
require __DIR__ . '/routes.php';
$app->run();
