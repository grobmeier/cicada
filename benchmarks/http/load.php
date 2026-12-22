<?php
declare(strict_types=1);

const ENGINES = ['plain','cicada','flight','slim','cached','automatic','production'];
const JOBS = ['hello','json','mixed','shared','distinct','missing','large'];

function fixture(string $job, int $i, int $worker): array
{
    $id = 'n' . $worker . '-' . $i;
    $last = $job === 'large' ? 999 : 99;
    $item = [0, intdiv($last + 1, 2), $last][$i % 3];
    if ($job === 'mixed') {
        $group = ($i * 7 + $worker * 3) % 25;
        $path = "/api/c$group";
        return match ($i % 3) {
            0 => [$path, 200, "list$group"],
            1 => ["$path/$id", 200, "show$group:$id"],
            2 => ["$path/$id/history", 200, "history$group:$id"],
        };
    }
    return match ($job) {
        'hello' => ["/hello/$id", 200, "Hello $id"],
        'json' => ["/events/$id", 200, '{"source":"' . $id . '","id":"123"}'],
        'missing' => ["/api/projects/$id/unknown", 404, 'Not Found'],
        'distinct' => ["/item$item/$id", 200, "item$item:$id"],
        default => ["/api/projects/$id/item$item", 200, "item$item:$id"],
    };
}

function context(string $app, string $job, string $batch)
{
    $options = ['header' => "X-App: $app\r\nX-Job: $job\r\nX-Batch: $batch",
                'timeout' => 10, 'follow_location' => false, 'ignore_errors' => true];
    if ($job === 'json') {
        $options['header'] .= "\r\nContent-Type: application/json";
        $options['method'] = 'POST';
        $options['content'] = '{"id":"123","kind":"created"}';
    }
    return stream_context_create(['http' => $options]);
}

function sendRequest($ctx, string $job, int $i, int $worker): int
{
    [$path, $status, $expected] = fixture($job, $i, $worker);
    $url = 'http://127.0.0.1:8080' . $path;
    $start = hrtime(true);
    $body = file_get_contents($url, false, $ctx);
    $duration = hrtime(true) - $start;
    $headers = http_get_last_response_headers();
    $type = $job === 'json' ? 'application/json' : 'text/plain';
    if ($body !== $expected || !str_contains($headers[0], " $status ")
        || stripos(implode("\n", $headers), "Content-Type: $type") === false) {
        throw new RuntimeException(json_encode([$path,$headers,substr((string)$body,0,180),$expected]));
    }
    return $duration;
}

function preflight(): void
{
    foreach (ENGINES as $app) {
        foreach (JOBS as $job) {
            $ctx = context($app, $job, 'warm');
            for ($i=0;$i<6;++$i) sendRequest($ctx, $job, $i, 0);
        }
    }
    foreach (JOBS as $job) {
        if (!is_file("/tmp/cache/$job.php")) throw new RuntimeException("No Slim cache for $job");
    }
}

function client(string $app, string $job, string $batch, int $worker, int $size): void
{
    $ctx = context($app, $job, 'warm');
    for ($i=0; $i<12; ++$i) sendRequest($ctx,$job,$i,$worker);
    $ctx = context($app, $job, $batch);
    echo "ready\n";
    fgets(STDIN);
    $start = hrtime(true);
    for ($i=0; $i<$size; ++$i) {
        $times[] = sendRequest($ctx,$job,$i,$worker);
    }
    $end = hrtime(true);
    echo json_encode(compact('start','end','times'), JSON_THROW_ON_ERROR);
}

function batch(string $app, string $job, string $label, int $size): array
{
    for ($worker=0; $worker<4; ++$worker) {
        $children[] = proc_open([PHP_BINARY, '-n', '-d', 'display_errors=stderr', __FILE__, 'client',
            $app, $job, $label, $worker, $size], [['pipe','r'],['pipe','w']], $pipes);
        $streams[] = $pipes;
    }
    foreach ($streams as [, $output]) {
        if (fgets($output) !== "ready\n") throw new RuntimeException("warmup $label");
    }
    foreach ($streams as [$input]) {
        fwrite($input, "go\n");
        fclose($input);
    }
    $times = [];
    foreach ($streams as $i => [, $output]) {
        $result = json_decode(stream_get_contents($output),true,flags: JSON_THROW_ON_ERROR);
        fclose($output);
        if (proc_close($children[$i])) throw new RuntimeException("client $label");
        $results[] = $result;
        array_push($times, ...$result['times']);
    }
    $duration = max(array_column($results,'end')) - min(array_column($results,'start'));
    $n = count($times);
    if ($n !== $size * 4) throw new RuntimeException("short batch $label");
    sort($times,SORT_NUMERIC);
    return [$n, round(1e9*$n/$duration,2), $times[intdiv($n,2)-1]/1000, $times[(int)ceil(.95*$n)-1]/1000, $times];
}

function probe(string $app, string $job): void
{
    $ctx = context($app,$job,'probe');
    for ($i=0; $i<12; ++$i) sendRequest($ctx,$job,$i,0);
}

function workers(string $app): array
{
    $ctx = context($app,'memory','mem');
    $workers = [];
    for ($i=0; $i<64 && count($workers)<4; ++$i) {
        $body = file_get_contents('http://127.0.0.1:8080/mem',false,$ctx);
        [$pid,$memory,$version,$opcache] = json_decode($body,true,flags: JSON_THROW_ON_ERROR);
        if ($opcache !== '1' || $version !== '8.4.29') throw new RuntimeException("Unexpected environment");
        $workers[$pid] = $memory;
    }
    if (count($workers)!==4) throw new RuntimeException("Missing worker $app");
    return $workers;
}

if ($argv[1] === 'client') {
    client($argv[2],$argv[3],$argv[4],(int)$argv[5],(int)$argv[6]);
    exit;
}
$smoke = $argv[1] === 'smoke';
foreach (ENGINES as $app) {
    foreach (['hello','json'] as $job) {
        $ctx = context($app,$job,'small');
        for ($i=0; $i<40; ++$i) sendRequest($ctx,$job,$i,0);
    }
}
foreach (ENGINES as $app) $small[$app] = workers($app);
preflight();
if ($smoke) { echo "All 49 HTTP cases passed.\n"; exit; }
$run = (int)$argv[1];
$jobs = JOBS;
$engines = ENGINES;
if ($run===2) {
    $jobs = array_reverse($jobs);
    $engines = array_reverse($engines);
}
if ($run===3) {
    $jobs = ['distinct','mixed','json','large','hello','missing','shared'];
    $engines = ['slim','flight','plain','cached','automatic','cicada','production'];
}
foreach ($jobs as $job) {
    foreach ($engines as $app) probe($app,$job);
    for ($round=1; $round<=7; ++$round) {
        foreach ($engines as $app) {
            $label = "$app-$job-$round";
            $measurements[$label] = batch($app,$job,$label,75);
        }
        $engines[] = array_shift($engines);
    }
    fwrite(STDERR,"$job complete\n");
}
foreach (ENGINES as $app) {
    $resident[$app] = workers($app);
    foreach (file("/tmp/$app.log",FILE_IGNORE_NEW_LINES) as $line) {
        [$label,$pid,$allocated,$us,$status] = explode(' ',$line);
        if (!isset($measurements[$label])) continue;
        $server[$label][] = (int)$us;
        $reserved[$label][] = (int)$allocated;
        if (!isset($resident[$app][$pid])) throw new RuntimeException('worker restarted');
    }
}
foreach (file('/tmp/peaks',FILE_IGNORE_NEW_LINES) as $line) {
    [$app,$job,$peak] = explode(' ',$line);
    $peaks[$app][$job][] = (int)$peak;
}
foreach ($measurements as $label => $metrics) {
    [$app,$job] = explode('-',$label);
    if (count($server[$label]) !== $metrics[0] || count($peaks[$app][$job])!==12) {
        throw new RuntimeException("incomplete metrics $label");
    }
}
echo json_encode(compact('run','measurements','server','reserved','peaks','resident','small'), JSON_THROW_ON_ERROR),"\n";
