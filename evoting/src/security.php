<?php
/**
 * Session, CSRF, rate limiting, auth guards and small helpers.
 */
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    return str_starts_with((string) config('app_url'), 'https://');
}

function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

/** Group admins (role 2) and system admins (role 3 and above) need a second factor. */
function is_admin_role(int $role): bool
{
    return $role >= 2;
}

// ─── Session ───────────────────────────────────
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = request_is_https() || str_starts_with((string) config('app_url'), 'https://');
    session_name('EVOTING_SESSION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_secure', $secure ? '1' : '0');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string) max((int) config('session_idle'), 1440));
    session_start();

    if (empty($_SESSION['user_id'])) {
        return;
    }
    $now = time();
    $idle = (int) config('session_idle');
    $absolute = (int) config('session_absolute');
    $expired = (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > $idle)
        || (isset($_SESSION['login_time']) && ($now - (int) $_SESSION['login_time']) > $absolute);

    if ($expired) {
        destroy_session();
        session_start();
        session_regenerate_id(true);
        flash_set('error', 'Your session expired. Please sign in again.');
    } else {
        $_SESSION['last_activity'] = $now;
    }
}

function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $p['path'],
            'domain' => $p['domain'],
            'secure' => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function login_user(array $user, bool $mfaVerified = false): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['user_role'] = (int) $user['role'];
    $_SESSION['user_name'] = (string) $user['name'];
    $_SESSION['auth_version'] = (int) $user['auth_version'];
    $_SESSION['login_time'] = time();
    $_SESSION['last_activity'] = time();
    $_SESSION['mfa_verified'] = !is_admin_role((int) $user['role']) || $mfaVerified;
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset(
        $_SESSION['webauthn_creation_options'],
        $_SESSION['webauthn_request_options'],
        $_SESSION['mfa_pending']
    );
}

function admin_mfa_pending_set(array $user): void
{
    session_regenerate_id(true);
    unset(
        $_SESSION['user_id'],
        $_SESSION['user_role'],
        $_SESSION['user_name'],
        $_SESSION['auth_version'],
        $_SESSION['login_time'],
        $_SESSION['last_activity'],
        $_SESSION['mfa_verified'],
        $_SESSION['webauthn_creation_options'],
        $_SESSION['webauthn_request_options']
    );
    $_SESSION['mfa_pending'] = [
        'user_id' => (int) $user['id'],
        'role' => (int) $user['role'],
        'auth_version' => (int) $user['auth_version'],
        'name' => (string) $user['name'],
        'started' => time(),
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/** @return array<string, mixed>|null */
function admin_mfa_pending_get(): ?array
{
    $pending = $_SESSION['mfa_pending'] ?? null;
    if (!is_array($pending) || empty($pending['user_id'])) {
        return null;
    }
    if ((time() - (int) ($pending['started'] ?? 0)) > 300) {
        unset($_SESSION['mfa_pending']);
        return null;
    }
    return $pending;
}

function admin_mfa_pending_clear(): void
{
    unset($_SESSION['mfa_pending']);
}

function logout_current_user(): void
{
    destroy_session();
}

// ─── Flash messages ────────────────────────────
function flash_set(string $key, string $message): void
{
    $_SESSION['flash_' . $key] = $message;
}

function flash_get(string $key): string
{
    $k = 'flash_' . $key;
    $msg = (string) ($_SESSION[$k] ?? '');
    unset($_SESSION[$k]);
    return $msg;
}

// ─── JSON responses ────────────────────────────
function json_response(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

function json_error(string $message, int $status = 400): never
{
    json_response(['success' => false, 'message' => $message], $status);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode((string) $raw, true);
    if (!is_array($data)) {
        json_error('Invalid request.', 400);
    }
    return $data;
}

function redirect_to(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// ─── CSRF ──────────────────────────────────────
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_verify(bool $json = false): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    if (!is_string($sent) || $sent === '' || $expected === '' || !hash_equals($expected, $sent)) {
        if ($json) {
            json_error('Invalid or missing security token. Refresh the page and try again.', 403);
        }
        http_response_code(403);
        flash_set('error', 'Your form expired. Please try again.');
        exit('Invalid request.');
    }
}

// ─── Auth guards ───────────────────────────────
function current_user(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }
    if (empty($_SESSION['user_id'])) {
        return $cached = null;
    }

    $stmt = db_query(
        'SELECT id, name, mobile, address, photo, role, status, auth_version, created_at
         FROM users WHERE id = ? AND status = 1 LIMIT 1',
        'i',
        [(int) $_SESSION['user_id']]
    );
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || (int) $row['auth_version'] !== (int) ($_SESSION['auth_version'] ?? -1)) {
        // Account removed, not approved, or password changed elsewhere.
        destroy_session();
        session_start();
        session_regenerate_id(true);
        return $cached = null;
    }
    return $cached = $row;
}

function require_login(?int $role = null, bool $json = false, string $loginUrl = '../index.php'): array
{
    $user = current_user();
    if (!$user || ($role !== null && (int) $user['role'] !== $role)) {
        if ($json) {
            if (!$user) {
                json_error('Not authenticated.', 401);
            }
            json_error('Access denied.', 403);
        }
        flash_set('error', $user ? 'You do not have access to that page.' : 'Please sign in to continue.');
        redirect_to($loginUrl);
    }
    if (is_admin_role((int) $user['role']) && ($_SESSION['mfa_verified'] ?? false) !== true) {
        if ($json) {
            json_error('Second factor required.', 403);
        }
        flash_set('error', 'Complete second-factor sign-in to continue.');
        redirect_to('../index.php');
    }
    return $user;
}

/** True when the app runs on localhost over HTTP (development only). */
function is_local_http(): bool
{
    $origin = (string) config('webauthn_origin');
    return str_starts_with($origin, 'http://')
        && in_array(webauthn_rp_id(), ['localhost', '127.0.0.1', '[::1]'], true);
}

// ─── Rate limiting ─────────────────────────────
function login_failure_count(string $mobile, string $ip): int
{
    $cutoff = date('Y-m-d H:i:s', time() - ((int) config('login_window_minutes')) * 60);
    $stmt = db_query(
        'SELECT COUNT(*) AS c FROM login_attempts WHERE attempted_at >= ? AND (identifier = ? OR ip_address = ?)',
        'sss',
        [$cutoff, $mobile, $ip]
    );
    return (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
}

function record_login_failure(string $mobile, string $ip): void
{
    db_query('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    db_query(
        'INSERT INTO login_attempts (identifier, ip_address, attempted_at) VALUES (?, ?, NOW())',
        'ss',
        [$mobile, $ip]
    );
}

function clear_login_failures(string $mobile, string $ip): void
{
    db_query('DELETE FROM login_attempts WHERE identifier = ? OR ip_address = ?', 'ss', [$mobile, $ip]);
}

/**
 * Fixed-window rate limit. Returns true when the action is allowed.
 */
function rate_limit_allow(string $bucket, int $limit, int $windowSeconds): bool
{
    $cutoff = date('Y-m-d H:i:s', time() - $windowSeconds);
    db_query(
        'INSERT INTO rate_limits (bucket, attempts, window_start) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE
            attempts = IF(window_start < ?, 1, attempts + 1),
            window_start = IF(window_start < ?, NOW(), window_start)',
        'sss',
        [$bucket, $cutoff, $cutoff]
    );
    $stmt = db_query('SELECT attempts FROM rate_limits WHERE bucket = ? LIMIT 1', 's', [$bucket]);
    $attempts = (int) ($stmt->get_result()->fetch_assoc()['attempts'] ?? 0);
    return $attempts <= $limit;
}
