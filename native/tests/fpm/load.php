<?php
declare(strict_types=1);

const CLIENTS = 4;
const REQUESTS = 200;

function runClient(int $worker, string $case, int $count): void
{
    $context = stream_context_create(['http' => [
        'header' => "X-Case: $case\r\nX-Routes: $count",
        'timeout' => 5, 'follow_location' => false, 'ignore_errors' => true,
    ]]);
    $peak = $errors = 0;
    $times = [];
    for ($i = -20; $i < REQUESTS; ++$i) {
        if ($i === 0) {
            echo "ready\n";
            fgets(STDIN);
            $start = hrtime(true);
        }
        $id = "$worker-$i";
        $url = "http://127.0.0.1:8080/api/projects/$id/item" . ($count - 1);
        $t = hrtime(true);
        $body = file_get_contents($url, false, $context);
        $end = hrtime(true);
        $headers = http_get_last_response_headers();
        if ($body !== "ok $id" || !str_contains($headers[0], ' 200 ')
            || !preg_match('/^X-Peak: (\d+)/mi', implode("\n", $headers), $m)) {
            if ($errors === 0) {
                fwrite(STDERR, json_encode([$headers, $body, $id]) . PHP_EOL);
            }
            ++$errors;
        } else {
            $peak = max($peak, (int) $m[1]);
        }
        if ($i >= 0) {
            $times[] = $end - $t;
        }
    }
    echo json_encode(compact('start', 'end', 'times', 'peak', 'errors'), JSON_THROW_ON_ERROR);
}

function batch(string $case, int $count, int $round): void
{
    for ($i = 0; $i < CLIENTS; ++$i) {
        $children[] = proc_open([PHP_BINARY, '-n', __FILE__, 'client', $i, $case, $count],
            [['pipe', 'r'], ['pipe', 'w']], $pipes);
        $streams[] = $pipes;
    }
    foreach ($streams as [, $output]) {
        if (fgets($output) !== "ready\n") {
            throw new RuntimeException('Client failed during warm-up.');
        }
    }
    foreach ($streams as [$input]) {
        fwrite($input, "go\n");
        fclose($input);
    }
    $times = [];
    foreach ($streams as $i => [, $output]) {
        $result = json_decode(stream_get_contents($output), true, flags: JSON_THROW_ON_ERROR);
        fclose($output);
        if (proc_close($children[$i]) !== 0) {
            throw new RuntimeException('Client failed.');
        }
        $results[] = $result;
        array_push($times, ...$result['times']);
    }
    sort($times, SORT_NUMERIC);
    $duration = max(array_column($results, 'end')) - min(array_column($results, 'start'));
    $n = count($times);
    $errors = array_sum(array_column($results, 'errors'));
    printf("%s,%d,%d,%d,%.2f,%.2f,%.1f,%d,%d\n", $case, $count, $round, $n,
        $times[(int) ceil($n / 2) - 1] / 1000, $times[(int) ceil($n * .95) - 1] / 1000,
        $n * 1e9 / $duration, max(array_column($results, 'peak')), $errors);
    if ($errors || $n !== CLIENTS * REQUESTS) {
        throw new RuntimeException('Invalid HTTP results.');
    }
}

if (($argv[1] ?? '') === 'client') {
    runClient((int) $argv[2], $argv[3], (int) $argv[4]);
    exit;
}
echo "case,routes,round,requests,p50_us,p95_us,requests_per_sec,peak_php_bytes,errors\n";
foreach ([1, 100, 1000] as $count) {
    $cases = is_file('/tmp/after.php') ? ['plain', 'before', 'after'] : ['plain', 'before'];
    for ($round = 1; $round <= 6; ++$round) {
        foreach ($cases as $case) {
            batch($case, $count, $round);
        }
        $cases[] = array_shift($cases);
    }
}
