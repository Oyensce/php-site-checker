<?php

declare(strict_types=1);

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$requestPath = parse_url(is_string($requestUri) ? $requestUri : '/', PHP_URL_PATH);
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($requestPath === '/ok') {
    http_response_code(200);
    echo "ok\n";
    return true;
}
if ($requestPath === '/error') {
    http_response_code(500);
    echo "error\n";
    return true;
}
if ($requestPath === '/redirect') {
    header('Location: /ok', true, 302);
    return true;
}
if ($requestPath === '/loop') {
    header('Location: /loop', true, 302);
    return true;
}
if ($requestPath === '/slow') {
    sleep(3);
    http_response_code(200);
    echo "slow\n";
    return true;
}
if ($requestPath === '/head405') {
    if ($requestMethod === 'HEAD') {
        http_response_code(405);
        return true;
    }
    http_response_code(200);
    echo "ok\n";
    return true;
}

http_response_code(404);
echo "not found\n";
return true;
