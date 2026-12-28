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

if ($requestPath === '/chat/completions') {
    $requestBody = (string) file_get_contents('php://input');
    $decodedBody = json_decode($requestBody, true);
    $modelName = is_array($decodedBody) && is_string($decodedBody['model'] ?? null)
        ? $decodedBody['model'] : '';
    header('Content-Type: application/json');
    if (str_contains($modelName, '401')) {
        http_response_code(401);
        echo '{"error":"bad key"}';
        return true;
    }
    if (str_contains($modelName, '429')) {
        http_response_code(429);
        echo '{"error":"slow down"}';
        return true;
    }
    if (str_contains($modelName, '500')) {
        http_response_code(500);
        echo '{"error":"broken"}';
        return true;
    }
    if (str_contains($modelName, 'slow')) {
        sleep(3);
    }
    if (str_contains($modelName, 'malformed')) {
        echo 'not json at all';
        return true;
    }
    echo json_encode([
        'choices' => [['message' => ['content' => 'Likely cause: the page is missing. Check the URL path.']]],
    ]);
    return true;
}

http_response_code(404);
echo "not found\n";
return true;
