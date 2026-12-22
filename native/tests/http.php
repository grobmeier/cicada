<?php
declare(strict_types=1);

// Start the PHP development server on loopback before running this script.
function request(string $method, string $path, int $status, string $expected, string $body = '', string $type = 'application/json'): array
{
    $options = stream_context_create(['http' => [
        'method' => $method, 'content' => $body, 'header' => "Content-Type: $type",
        'ignore_errors' => true, 'timeout' => 3, 'follow_location' => false,
    ]]);
    $result = file_get_contents('http://127.0.0.1:8080' . $path, false, $options);
    $headers = http_get_last_response_headers();
    if (!str_contains($headers[0], " $status ") || $result !== $expected
        || !in_array('X-Content-Type-Options: nosniff', $headers, true)) {
        throw new RuntimeException("$method $path: " . json_encode([$headers, $result]));
    }
    return $headers;
}

if (($argv[1] ?? '') === 'compiled') {
    request('GET', '/hello/Ivan', 200, 'Hello Ivan');
    request('GET', '/hello/Ada', 200, 'Hello Ada');
    request('POST', '/hello/Ivan', 405, 'Method Not Allowed');
    echo "3 compiled loopback requests passed\n";
    exit;
}

if (($argv[1] ?? '') === 'templates') {
    foreach (['Ivan' => 'Ivan', '%3CIvan%3E' => '&lt;Ivan&gt;'] as $name => $escaped) {
        $body = <<<HTML
            <!doctype html>
            <html lang="en">
            <title>Greeting</title>
            <h1>Hello $escaped</h1>
            </html>

            HTML;
        $headers = request('GET', "/hello/$name", 200, $body);
        if (!in_array('Content-Type: text/html; charset=UTF-8', $headers, true)) {
            throw new RuntimeException('Expected HTML');
        }
    }
    request('HEAD', '/hello/Ivan', 200, '');
    echo "3 template loopback requests passed\n";
    exit;
}

request('GET', '/', 200, 'Cicada');
$headers = request('GET', '/hello/%3CIvan%3E?x=y', 200, 'Hello <Ivan>');
if (!in_array('Content-Type: text/plain; charset=UTF-8', $headers, true)) {
    throw new RuntimeException('Expected plain text');
}
request('HEAD', '/hello/Ivan', 200, '');
foreach (['GET', 'POST', 'OPTIONS'] as $method) {
    $headers = request($method, '/missing', 404, 'Not Found');
    if (preg_grep('/^Allow:/i', $headers)) {
        throw new RuntimeException('The 404 response has an Allow header.');
    }
}
foreach (['HEAD', 'OPTIONS'] as $method) {
    $headers = request($method, '/events/test', 405, $method === 'HEAD' ? '' : 'Method Not Allowed');
    if (!in_array('Allow: POST', $headers, true)) {
        throw new RuntimeException('Expected only POST for the event route.');
    }
}
$headers = request('POST', '/hello/Ivan', 405, 'Method Not Allowed');
if (!in_array('Allow: GET, HEAD', $headers, true)) {
    throw new RuntimeException('Incorrect Allow header');
}
$headers = request('POST', '/events/test', 200, '{"source":"test","id":"123"}', '{"id":"123"}', 'application/json; charset=utf-8');
if (!in_array('Content-Type: application/json', $headers, true)) {
    throw new RuntimeException('Expected JSON');
}
request('POST', '/events/test', 415, 'Expected JSON', '{}', 'text/plain');
request('POST', '/events/test', 400, 'Invalid JSON', '{');
request('POST', '/events/test', 422, 'Expected an event ID', '{}');
request('POST', '/events/test', 413, 'Content Too Large', str_repeat('x', 1048577));
echo "14 loopback requests passed\n";
