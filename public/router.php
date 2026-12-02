<?php
// Local PHP built-in server router. It forwards /api/* requests to the same front controller.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (str_starts_with($path, '/api/')) {
    require dirname(__DIR__) . '/api/index.php';
    return true;
}
$target = __DIR__ . $path;
if ($path !== '/' && is_file($target)) return false;
if ($path === '/' || $path === '/index.html') {
    require __DIR__ . '/index.html';
    return true;
}
http_response_code(404);
echo 'Not found';
return true;
