<?php
declare(strict_types=1);

use Cicada\Application;

// Identical front controller for both sides of the HTTP comparison.
require getenv('CICADA_BOOTSTRAP') ?: dirname(__DIR__) . '/Cicada.php';

$app = new Application();
$app->get('/hello/{name}', fn(string $name) => "Hello $name");
$app->run();
