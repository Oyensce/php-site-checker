<?php

declare(strict_types=1);

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/ok') {
    http_response_code(200);
    echo "ok\n";
    return true;
}

if ($path === '/redirect') {
    header('Location: /ok', true, 302);
    return true;
}

if ($path === '/slow') {
    sleep(3);
    http_response_code(200);
    echo "slow\n";
    return true;
}

http_response_code(404);
echo "not found\n";
return true;
