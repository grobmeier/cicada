<?php
declare(strict_types=1);

$app->get('/hello/{name}', fn(string $name) => "Hello $name");
