<?php
declare(strict_types=1);

/** Small health check for uptime monitoring. No session and no private details. */
define('EVOTING_HEALTH', true);
require_once __DIR__ . '/src/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
try {
    $res = db()->query('SELECT 1');
    if (!$res) {
        throw new RuntimeException('Database check failed.');
    }
    http_response_code(200);
    echo "ok\n";
} catch (Throwable $e) {
    http_response_code(503);
    echo "error\n";
}
