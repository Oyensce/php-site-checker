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

if ($requestPath === '/big') {
    http_response_code(200);
    echo str_repeat('x', 1100000);
    return true;
}
if ($requestPath === '/redirect-big') {
    header('Location: /ok', true, 302);
    echo str_repeat('x', 1100000);
    return true;
}
if ($requestPath === '/redirect-ftp') {
    header('Location: ftp://127.0.0.1/file', true, 302);
    return true;
}
if ($requestPath === '/head405error') {
    if ($requestMethod === 'HEAD') {
        http_response_code(405);
        return true;
    }
    http_response_code(500);
    echo "error\n";
    return true;
}
if ($requestPath === '/sitemap.xml') {
    header('Content-Type: application/xml');
    $host = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '127.0.0.1';
    echo '<?xml version="1.0" encoding="UTF-8"?>'
        . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
        . "<url><loc>http://{$host}/ok</loc></url>"
        . "<url><loc>http://{$host}/missing</loc></url></urlset>";
    return true;
}
if ($requestPath === '/sitemap-index.xml') {
    header('Content-Type: application/xml');
    $host = is_string($_SERVER['HTTP_HOST'] ?? null) ? $_SERVER['HTTP_HOST'] : '127.0.0.1';
    echo '<?xml version="1.0" encoding="UTF-8"?>'
        . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
        . "<sitemap><loc>http://{$host}/sitemap.xml</loc></sitemap></sitemapindex>";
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
    if (str_contains($modelName, 'big-reply')) {
        echo json_encode(['choices' => [['message' => ['content' => str_repeat('x', 300000)]]]]);
        return true;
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
