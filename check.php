<?php

declare(strict_types=1);

function usage(): void
{
    fwrite(STDERR, "Usage: php check.php [urls.txt] [--timeout=SECONDS]\n");
}

function checkWithCurl(string $url, int $timeout): ?int
{
    $handle = curl_init($url);
    if ($handle === false) {
        return null;
    }

    $options = [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_WRITEFUNCTION => static fn ($ch, string $data): int => strlen($data),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_USERAGENT => 'php-site-checker',
    ];

    $proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY') ?: getenv('http_proxy') ?: getenv('HTTP_PROXY');
    if (is_string($proxy) && $proxy !== '') {
        $options[CURLOPT_PROXY] = $proxy;
    }

    curl_setopt_array($handle, $options);
    $ok = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    curl_close($handle);

    if ($ok === false || $status === 0) {
        return null;
    }

    return $status;
}

function checkWithStreams(string $url, int $timeout): ?int
{
    $context = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => $timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "User-Agent: php-site-checker\r\n",
        ],
        'ssl' => [
            'verify_peer' => true,
            'verify_peer_name' => true,
        ],
    ]);

    $headers = @get_headers($url, false, $context);
    if ($headers === false || !isset($headers[0])) {
        return null;
    }

    if (preg_match('#^HTTP/\S+\s+(\d{3})#', $headers[0], $matches) !== 1) {
        return null;
    }

    return (int) $matches[1];
}

$file = 'urls.txt';
$timeout = 10;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--timeout=')) {
        $timeout = (int) substr($arg, strlen('--timeout='));
        if ($timeout < 1) {
            fwrite(STDERR, "Timeout must be at least 1 second.\n");
            exit(2);
        }
    } elseif ($arg === '-h' || $arg === '--help') {
        usage();
        exit(0);
    } elseif (str_starts_with($arg, '-')) {
        fwrite(STDERR, "Unknown option: {$arg}\n");
        usage();
        exit(2);
    } else {
        $file = $arg;
    }
}

if (!is_readable($file)) {
    fwrite(STDERR, "Cannot read file: {$file}\n");
    exit(2);
}

$lines = file($file, FILE_IGNORE_NEW_LINES);
if ($lines === false) {
    fwrite(STDERR, "Cannot read file: {$file}\n");
    exit(2);
}

$urls = [];
foreach ($lines as $line) {
    $url = trim($line);
    if ($url === '' || str_starts_with($url, '#')) {
        continue;
    }
    $urls[] = $url;
}

if ($urls === []) {
    fwrite(STDERR, "No URLs found in {$file}\n");
    exit(2);
}

$useCurl = function_exists('curl_init');
$failed = 0;

foreach ($urls as $url) {
    $start = microtime(true);
    $status = $useCurl ? checkWithCurl($url, $timeout) : checkWithStreams($url, $timeout);
    $elapsedMs = (int) round((microtime(true) - $start) * 1000);

    if ($status === null) {
        $failed++;
        printf("%s\tFAILED\t%d ms\n", $url, $elapsedMs);
        continue;
    }

    if ($status >= 400) {
        $failed++;
    }

    printf("%s\t%d\t%d ms\n", $url, $status, $elapsedMs);
}

exit($failed > 0 ? 1 : 0);
