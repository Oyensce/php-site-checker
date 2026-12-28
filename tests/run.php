<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$port = random_int(20000, 45000);
$base = "http://127.0.0.1:{$port}";

$server = proc_open(
    [PHP_BINARY, '-S', "127.0.0.1:{$port}", $root . '/tests/router.php'],
    [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ],
    $pipes,
    $root
);

if (!is_resource($server)) {
    fwrite(STDERR, "FAIL could not start local server\n");
    exit(1);
}

register_shutdown_function(static function () use ($server, $pipes): void {
    foreach ($pipes as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_terminate($server);
    proc_close($server);
});

$ready = false;
for ($i = 0; $i < 50; $i++) {
    $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
    if ($socket !== false) {
        fclose($socket);
        $ready = true;
        break;
    }
    usleep(100000);
}

if (!$ready) {
    fwrite(STDERR, "FAIL local server did not start\n");
    exit(1);
}

$failures = 0;

function check(string $name, bool $condition): void
{
    global $failures;
    if ($condition) {
        echo "PASS {$name}\n";
    } else {
        $failures++;
        echo "FAIL {$name}\n";
    }
}

function runChecker(array $args): array
{
    global $root;
    $command = array_merge([PHP_BINARY, $root . '/check.php'], $args);
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    return [$exit, (string) $stdout, (string) $stderr];
}

$urlsFile = tempnam(sys_get_temp_dir(), 'urls-');
file_put_contents($urlsFile, implode("\n", [
    "{$base}/ok",
    "{$base}/missing",
    "{$base}/redirect",
    'ftp://example.com/file',
]) . "\n");

[$exit, $stdout] = runChecker([$urlsFile, '--concurrency=2', '--json']);
$data = json_decode($stdout, true);

check('json output is an array of 4 results', is_array($data) && count($data) === 4);
check('200 status', ($data[0]['status'] ?? null) === 200);
check('404 status', ($data[1]['status'] ?? null) === 404);
check('redirect followed to final url', ($data[2]['status'] ?? null) === 200 && str_ends_with((string) ($data[2]['final_url'] ?? ''), '/ok'));
check('non-http url rejected', ($data[3]['status'] ?? null) === null && ($data[3]['error'] ?? null) !== null);
check('exit code 1 when a check fails', $exit === 1);

$slowFile = tempnam(sys_get_temp_dir(), 'urls-');
file_put_contents($slowFile, "{$base}/slow\n{$base}/ok\n");
[$exit, $stdout] = runChecker([$slowFile, '--timeout=2', '--concurrency=1', '--json']);
$data = json_decode($stdout, true);
check('timeout is reported as failure', ($data[0]['status'] ?? null) === null && ($data[0]['error'] ?? null) !== null);
check('run continues after timeout', ($data[1]['status'] ?? null) === 200);

[$exit, $stdout, $stderr] = runChecker(['/path/that/does/not/exist.txt']);
check('wrong file exits with code 2', $exit === 2 && str_contains($stderr, 'Cannot read file'));

unlink($urlsFile);
unlink($slowFile);

if ($failures > 0) {
    echo "{$failures} test(s) failed\n";
    exit(1);
}

echo "All tests passed\n";
