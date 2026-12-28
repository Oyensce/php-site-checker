<?php

declare(strict_types=1);

function usage(): void
{
    fwrite(STDERR, "Usage: php check.php [urls.txt] [--timeout=SECONDS] [--concurrency=N] [--json]\n");
}

$file = 'urls.txt';
$timeout = 10;
$concurrency = 5;
$json = false;

foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--timeout=')) {
        $timeout = (int) substr($arg, strlen('--timeout='));
        if ($timeout < 1) {
            fwrite(STDERR, "Timeout must be at least 1 second.\n");
            exit(2);
        }
    } elseif (str_starts_with($arg, '--concurrency=')) {
        $concurrency = (int) substr($arg, strlen('--concurrency='));
        if ($concurrency < 1) {
            fwrite(STDERR, "Concurrency must be at least 1.\n");
            exit(2);
        }
    } elseif ($arg === '--json') {
        $json = true;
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

if (!function_exists('curl_multi_init')) {
    fwrite(STDERR, "The cURL extension is required.\n");
    exit(2);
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

$results = [];
$queue = [];

foreach ($urls as $index => $url) {
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    $host = parse_url($url, PHP_URL_HOST);
    if (!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '') {
        $results[$index] = [
            'url' => $url,
            'final_url' => $url,
            'status' => null,
            'time_ms' => 0,
            'error' => 'Only http and https URLs are allowed.',
        ];
        continue;
    }
    $queue[] = $index;
}

$proxy = getenv('https_proxy') ?: getenv('HTTPS_PROXY') ?: getenv('http_proxy') ?: getenv('HTTP_PROXY');

$multi = curl_multi_init();
$active = [];
$next = 0;

$addHandle = static function () use (&$next, &$active, $queue, $urls, $timeout, $proxy, $multi): bool {
    if ($next >= count($queue)) {
        return false;
    }

    $index = $queue[$next];
    $next++;

    $handle = curl_init($urls[$index]);
    if ($handle === false) {
        return true;
    }

    $options = [
        CURLOPT_RETURNTRANSFER => false,
        CURLOPT_WRITEFUNCTION => static fn ($ch, string $data): int => strlen($data),
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => $timeout,
        CURLOPT_USERAGENT => 'php-site-checker',
    ];

    if (is_string($proxy) && $proxy !== '') {
        $host = strtolower((string) parse_url($urls[$index], PHP_URL_HOST));
        $noProxy = getenv('no_proxy') ?: getenv('NO_PROXY') ?: '';
        $skipProxy = false;
        foreach (explode(',', (string) $noProxy) as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry !== '' && ($host === $entry || str_ends_with($host, '.' . ltrim($entry, '.')))) {
                $skipProxy = true;
                break;
            }
        }
        if (!$skipProxy) {
            $options[CURLOPT_PROXY] = $proxy;
        }
    }

    curl_setopt_array($handle, $options);
    curl_multi_add_handle($multi, $handle);
    $active[(int) $handle] = [$index, $handle];

    return true;
};

while (count($active) < $concurrency && $addHandle()) {
}

do {
    $status = curl_multi_exec($multi, $running);
    if ($status !== CURLM_OK) {
        break;
    }

    while ($info = curl_multi_info_read($multi)) {
        $handle = $info['handle'];
        [$index] = $active[(int) $handle];
        unset($active[(int) $handle]);

        $httpStatus = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $finalUrl = (string) curl_getinfo($handle, CURLINFO_EFFECTIVE_URL);
        $timeMs = (int) round((float) curl_getinfo($handle, CURLINFO_TOTAL_TIME) * 1000);
        $error = $info['result'] !== CURLE_OK ? curl_error($handle) : null;

        if ($error === '') {
            $error = 'Request failed.';
        }

        $results[$index] = [
            'url' => $urls[$index],
            'final_url' => $finalUrl !== '' ? $finalUrl : $urls[$index],
            'status' => $httpStatus > 0 ? $httpStatus : null,
            'time_ms' => $timeMs,
            'error' => $error,
        ];

        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);

        while (count($active) < $concurrency && $addHandle()) {
        }
    }

    if ($running > 0) {
        curl_multi_select($multi, 1.0);
    }
} while ($running > 0 || $active !== []);

curl_multi_close($multi);
ksort($results);
$results = array_values($results);

$failed = 0;
foreach ($results as $result) {
    if ($result['error'] !== null || $result['status'] === null || $result['status'] >= 400) {
        $failed++;
    }
}

if ($json) {
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} else {
    foreach ($results as $result) {
        $statusText = $result['status'] === null ? 'FAILED' : (string) $result['status'];
        printf("%s\t%s\t%d ms\t%s\n", $result['url'], $statusText, $result['time_ms'], $result['final_url']);
    }
}

exit($failed > 0 ? 1 : 0);
