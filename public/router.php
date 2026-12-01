<?php

declare(strict_types=1);
$requestPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$staticFile = realpath(__DIR__ . $requestPath);
if ($staticFile && str_starts_with($staticFile, __DIR__ . '/assets/') && is_file($staticFile)) {
    return false;
}
require __DIR__ . '/index.php';
