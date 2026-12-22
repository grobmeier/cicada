<?php
declare(strict_types=1);

$path = $_SERVER['REQUEST_URI'];
$method = $_SERVER['REQUEST_METHOD'];
if ($job === 'hello') {
    if ($method === 'GET' && preg_match('~^/hello/([^/]+)$~D', $path, $m)) {
        echo 'Hello ' . rawurldecode($m[1]);
        return;
    }
} elseif ($job === 'json') {
    if ($method === 'POST' && preg_match('~^/events/([^/]+)$~D', $path, $m)) {
        $event = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
        echo json_encode(['source' => rawurldecode($m[1]), 'id' => $event['id']], JSON_THROW_ON_ERROR);
        return;
    }
} elseif ($job === 'mixed') {
    $handlers = [];
    for ($i = 0; $i < 25; ++$i) {
        $base = "/api/c$i";
        $handlers['GET'][$base]['list'] = static fn() => "list$i";
        $handlers['GET'][$base]['show'] = static fn($id) => "show$i:$id";
        $handlers['POST'][$base]['save'] = static fn($id) => "save$i:$id";
        $handlers['GET'][$base]['history'] = static fn($id) => "history$i:$id";
    }
    if (preg_match('~^(/api/c[0-9]+)(?:/([^/]+)(/history)?)?$~D', $path, $m)) {
        $action = isset($m[3]) ? 'history' : (!isset($m[2]) ? 'list' : ($method === 'POST' ? 'save' : 'show'));
        if (isset($handlers[$method][$m[1]][$action])) {
            echo $handlers[$method][$m[1]][$action](rawurldecode($m[2] ?? ''));
            return;
        }
    }
} else {
    // Handwritten dispatch table for this specific path grammar.
    $handlers = [];
    for ($i = 0; $i < $count; ++$i) {
        $handlers["item$i"] = static fn(string $id) => "item$i:$id";
    }
    $pattern = $job === 'distinct' ? '~^/(item[0-9]+)/([^/]+)$~D' : '~^/api/projects/([^/]+)/(item[0-9]+)$~D';
    if ($method === 'GET' && preg_match($pattern, $path, $m)) {
        [$key, $id] = $job === 'distinct' ? [$m[1], $m[2]] : [$m[2], $m[1]];
        if (isset($handlers[$key])) {
            echo $handlers[$key](rawurldecode($id));
            return;
        }
    }
}
http_response_code(404);
echo 'Not Found';
