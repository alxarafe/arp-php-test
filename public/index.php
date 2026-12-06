<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use ArpPhpTest\Application;

header('Content-Type: application/json; charset=utf-8');
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
if (!is_string($requestUri)) {
    $requestUri = '/';
}
if (parse_url($requestUri, PHP_URL_PATH) !== '/health') {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    return;
}
try {
    $manager = Application::modules();
    $manager->boot();
    $modules = array_column($manager->list(), 'state', 'id');
    echo json_encode(['status' => 'ok', 'modules' => $modules], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log($error->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'unavailable']);
}
