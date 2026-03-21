<?php
// ─── Database Configuration ───────────────────
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'voting');

// ─── Session start (safe) ─────────────────────
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ─── Connect ──────────────────────────────────
$connect = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if (!$connect) {
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . mysqli_connect_error()]));
}

mysqli_set_charset($connect, 'utf8mb4');

// ─── Helper: safe redirect ────────────────────
function redirect($url) {
    header("Location: $url");
    exit();
}

// ─── Helper: JSON response ────────────────────
function json_response($data) {
    header('Content-Type: application/json');
    echo json_encode($data);
    exit();
}

// ─── Helper: sanitize ─────────────────────────
function sanitize($conn, $value) {
    return mysqli_real_escape_string($conn, htmlspecialchars(strip_tags(trim($value))));
}
?>
