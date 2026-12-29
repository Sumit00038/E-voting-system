<?php
/**
 * Application bootstrap. Every page and API file must include this first.
 */
declare(strict_types=1);

if (defined('APP_ROOT')) {
    return;
}
define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = require APP_ROOT . '/config/config.php';

require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/src/db.php';
require_once APP_ROOT . '/src/security.php';
require_once APP_ROOT . '/src/icons.php';
require_once APP_ROOT . '/src/upload.php';
require_once APP_ROOT . '/src/mailer.php';
require_once APP_ROOT . '/src/webauthn.php';
require_once APP_ROOT . '/src/mfa.php';
require_once APP_ROOT . '/src/merkle.php';
require_once APP_ROOT . '/src/anchor.php';

function config(?string $key = null): mixed
{
    $config = $GLOBALS['config'] ?? [];
    return $key === null ? $config : ($config[$key] ?? null);
}

/** Remove secrets and vote-choice fields before anything is written to a log. */
function app_log_sanitize(array $context): array
{
    $out = [];
    foreach ($context as $key => $value) {
        $name = strtolower((string) $key);
        if (preg_match('/pass|secret|token|code|ballot|choice|candidate|voter|credential/', $name)) {
            continue;
        }
        if (is_array($value)) {
            $out[$key] = app_log_sanitize($value);
        } elseif (is_scalar($value) || $value === null) {
            $out[$key] = $value;
        }
    }
    return $out;
}

function app_log(string $channel, string $message, array $context = []): void
{
    $dir = APP_ROOT . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $context = app_log_sanitize($context);
    $line = sprintf(
        "[%s] %s: %s%s\n",
        date('Y-m-d H:i:s'),
        $channel,
        $message,
        $context ? ' ' . json_encode($context, JSON_UNESCAPED_SLASHES) : ''
    );
    @file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
}

// ─── Error handling: never show internal details to users ───
error_reporting(E_ALL);
ini_set('display_errors', config('app_debug') ? '1' : '0');
ini_set('display_startup_errors', config('app_debug') ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', APP_ROOT . '/storage/logs/php-error.log');

set_exception_handler(static function (Throwable $e): void {
    app_log('error', $e->getMessage(), ['file' => $e->getFile(), 'line' => $e->getLine()]);
    if (!headers_sent()) {
        http_response_code(500);
    }
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    $wantsJson = str_contains($uri, '/api/') || str_contains($accept, 'application/json');
    if ($wantsJson) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.']);
    } else {
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        echo '<!doctype html><meta charset="utf-8"><title>Error</title><p>Something went wrong. Please try again.</p>';
    }
    exit;
});

if (PHP_SAPI === 'cli') {
    return;
}

// ─── Security headers ───
if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cross-Origin-Resource-Policy: same-origin');
    header('X-Permitted-Cross-Domain-Policies: none');
    // Inline styles and scripts are still used until the Bootstrap migration (Phase 8).
    header(
        "Content-Security-Policy: default-src 'self'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        . "font-src 'self' https://fonts.gstatic.com; "
        . "script-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data:; connect-src 'self'; "
        . "base-uri 'self'; form-action 'self'; frame-ancestors 'none'"
    );
    if (request_is_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

if (!defined('EVOTING_HEALTH')) {
    start_session();
}
