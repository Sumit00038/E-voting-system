<?php
/**
 * Database connection (single shared connection per request).
 */
declare(strict_types=1);

function db(): mysqli
{
    static $conn = null;
    if ($conn instanceof mysqli) {
        return $conn;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    try {
        $conn = new mysqli(
            (string) config('db_host'),
            (string) config('db_user'),
            (string) config('db_pass'),
            (string) config('db_name'),
            (int) config('db_port')
        );
        $conn->set_charset('utf8mb4');
        // Keep MySQL NOW() in the same timezone as PHP date()/time().
        $offset = date('P');
        $conn->query("SET time_zone = '" . $conn->real_escape_string($offset) . "'");
    } catch (Throwable $e) {
        app_log('db', 'Connection failed: ' . $e->getMessage());
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => 'Service temporarily unavailable. Please try again later.']);
        exit;
    }
    return $conn;
}

/**
 * Run a prepared query and return the statement.
 */
function db_query(string $sql, string $types = '', array $params = []): mysqli_stmt
{
    $stmt = db()->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt;
}
