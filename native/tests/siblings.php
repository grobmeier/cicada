<?php
declare(strict_types=1);

use Cicada\Application;
use Cicada\Request;

require $argv[1] ?? dirname(__DIR__) . '/Cicada.php';

function probe(Application $app, string $path, string $body, int $status = 200, string $method = 'GET'): void
{
    $result = $app->handle(new Request($method, $path));
    if ($result->status !== $status || $result->body !== $body) {
        throw new RuntimeException("Unexpected response to $method $path");
    }
}

$app = new Application();
$app->get('/team/{id}/first', static fn($id) => "one $id");
$app->get('/team/{id}/second', static fn($id) => "two $id");
$app->post('/team/{other}/second', static fn($other) => "post $other");
$app->get('/team/{user}/0', static fn($user) => $user);
$app->get('/team/{user}/', static fn($user) => "empty $user");
$app->get('/team/{user}/profile.json', static fn($user) => "json $user");
$app->get('/team/{user}/a/b', static fn($user) => "deep $user");
$app->get('/team/{user}/a/{page}', static fn($page, $user) => "$page $user");
$app->get('/org/{org}/team/{user}/a', static fn() => 'first');
$app->get('/org/{org}/team/{user}/b', static fn($user, $org) => "$org:$user");

probe($app, '/team/42/first', 'one 42');
probe($app, '/team/42/second', 'two 42');
probe($app, '/team/9/second', 'post 9', 200, 'POST');
probe($app, '/team/10/0', '10');
probe($app, '/team/12/', 'empty 12');
probe($app, '/team/13/profile.json', 'json 13');
probe($app, '/team/14/a/b', 'deep 14');
probe($app, '/team/15/a/c', 'c 15');
probe($app, '/org/16/team/17/b', '16:17');

$clone = clone $app;
$clone->get('/org/{org}/team/{user}/clone', static fn() => 'clone');
$app->get('/org/{org}/team/{user}/original', static fn() => 'original');
probe($app, '/org/1/team/2/clone', 'Not Found', 404);
probe($clone, '/org/1/team/2/original', 'Not Found', 404);

foreach (['a', 'b', '.', '..', 'a?', 'a#', 'a%', 'a\\b', "a\0", 'a{b}', '{org}', "bad\n"] as $leaf) {
    try {
        $app->get("/org/{org}/team/{user}/$leaf", static fn() => 'invalid');
        throw new RuntimeException('Invalid or duplicate route accepted');
    } catch (InvalidArgumentException) {
    }
}
probe($app, '/org/1/team/2/b', '1:2');

foreach (['/team/../first', '/team/%2e/first', '/team/a%2fb/first', '/team/a%5Cb/first'] as $path) {
    probe($app, $path, 'Bad Request', 400);
}
probe($app, '/team/%252f/first?ignore=%2f', 'one %2f');
probe($app, '/team/A%3FB/first?ignore=1', 'one A?B');
echo "Sibling, clone and decoding checks passed\n";

// A path can end at the same segment where another route continues.
foreach ([false, true] as $reverse) {
    $app = new Application();
    $routes = [
        static fn() => $app->get('/rooms/{room}', static fn($room) => "room $room"),
        static fn() => $app->post('/rooms/{id}', static fn($id) => "save $id"),
        static fn() => $app->get('/rooms/{room}/', static fn($room) => "slash $room"),
        static fn() => $app->get('/rooms/{room}/users', static fn($room) => "users $room"),
        static fn() => $app->get('/rooms/{room}/users/{user}', static fn($user) => "user $user"),
        static fn() => $app->get('/rooms/{room}/{other}', static fn($other) => "other $other"),
        static fn() => $app->get('/rooms/{room}/users/end', static fn() => 'end'),
        static fn() => $app->query('HEAD', '/rooms/{id}', static fn($id) => "head $id"),
        static fn() => $app->get('/rooms/{room}//end', static fn($room) => "double $room"),
    ];
    foreach ($reverse ? array_reverse($routes) : $routes as $register) {
        $register();
    }
    probe($app, '/rooms/3', 'room 3');
    probe($app, '/rooms/3', 'save 3', 200, 'POST');
    probe($app, '/rooms/3', 'head 3', 200, 'HEAD');
    probe($app, '/rooms/3/', 'slash 3');
    probe($app, '/rooms/3/users', 'users 3');
    probe($app, '/rooms/3/users/9', 'user 9');
    probe($app, '/rooms/3/else', 'other else');
    probe($app, '/rooms/3/users/end', 'end');
    probe($app, '/rooms/3//end', 'double 3');
    probe($app, '/rooms/3/users/end/x', 'Not Found', 404);
    $response = $app->handle(new Request('PUT', '/rooms/3'));
    $expected = $reverse ? 'HEAD, POST, GET' : 'GET, POST, HEAD';
    if ($response->status !== 405 || $response->allow !== $expected) {
        throw new RuntimeException('Unexpected method order');
    }
    $copy = clone $app;
    $copy->post('/rooms/{x}/users', static fn($x) => "copy $x");
    probe($copy, '/rooms/4/users', 'copy 4', 200, 'POST');
    probe($app, '/rooms/4/users', 'Method Not Allowed', 405, 'POST');
}
echo "Parent paths and method ordering passed\n";

$app = new Application();
$app->get('/a/{id}', static fn($id) => "a $id");
$app->get('/b/{id}/{part}', static fn($part, $id) => "$id $part");
$app->get('/c/{id}', static fn($id) => "c $id");
$app->get('/d/sub/{id}', static fn($id) => "d $id");
$app->get('/e/sub/{name}', static fn($name) => "e $name");
foreach (['/f/sub/{name}/{name}', '/e/sub/{different}', '/f/sub/{name!}'] as $pattern) {
    try {
        $app->get($pattern, static fn() => 'invalid');
        throw new RuntimeException("Invalid route accepted: $pattern");
    } catch (InvalidArgumentException) {
    }
}
probe($app, '/a/1', 'a 1');
probe($app, '/b/2/3', '2 3');
probe($app, '/c/4', 'c 4');
probe($app, '/d/sub/5', 'd 5');
probe($app, '/e/sub/6', 'e 6');
echo "Parameter names and offsets passed\n";
