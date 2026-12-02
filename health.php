<?php
declare(strict_types=1);

/**
 * OBE360 — Load Balancer Health Check Endpoint
 */
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/config/db.php';

try {
    $pdo = db();
    $pdo->query('SELECT 1');
    http_response_code(200);
    echo json_encode([
        'status'    => 'healthy',
        'service'   => 'obe360',
        'timestamp' => gmdate('c'),
    ]);
} catch (Throwable $e) {
    http_response_code(503);
    echo json_encode([
        'status'    => 'unhealthy',
        'service'   => 'obe360',
        'timestamp' => gmdate('c'),
    ]);
}
