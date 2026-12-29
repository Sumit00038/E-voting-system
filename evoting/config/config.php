<?php
/**
 * Application configuration.
 * Values come from the .env file in the app root (not committed) or defaults.
 */
declare(strict_types=1);

function load_env_file(string $path): array
{
    $vars = [];
    if (!is_file($path)) {
        return $vars;
    }
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'") && str_ends_with($value, $value[0])) {
            $value = substr($value, 1, -1);
        }
        $vars[$key] = $value;
    }
    return $vars;
}

$env = load_env_file(dirname(__DIR__) . '/.env');
$get = static function (string $key, mixed $default = null) use ($env): mixed {
    if (array_key_exists($key, $env)) {
        return $env[$key];
    }
    $fromEnv = getenv($key);
    return $fromEnv === false ? $default : $fromEnv;
};

$appEnv = (string) $get('APP_ENV', 'production');
$debugRequested = filter_var(
    $get('APP_DEBUG', $appEnv !== 'production' ? 'true' : 'false'),
    FILTER_VALIDATE_BOOLEAN
);
// Production never shows detailed errors, even if APP_DEBUG was left on.
$appDebug = $appEnv === 'production' ? false : $debugRequested;

$appUrl = rtrim((string) $get('APP_URL', 'http://localhost/evoting'), '/');
$origin = rtrim((string) $get('WEBAUTHN_ORIGIN', $appUrl), '/');
$rpId = strtolower(trim((string) $get('WEBAUTHN_RP_ID', (string) (parse_url($appUrl, PHP_URL_HOST) ?: 'localhost'))));

return [
    'app_env' => $appEnv,
    'app_debug' => $appDebug,
    'app_url' => $appUrl,
    'app_key' => (string) $get('APP_KEY', ''),
    'webauthn_rp_id' => $rpId,
    'webauthn_origin' => $origin,

    'db_host' => (string) $get('DB_HOST', '127.0.0.1'),
    'db_port' => (int) $get('DB_PORT', 3306),
    'db_user' => (string) $get('DB_USER', 'root'),
    'db_pass' => (string) $get('DB_PASS', ''),
    'db_name' => (string) $get('DB_NAME', 'voting'),

    'session_idle' => max(300, (int) $get('SESSION_IDLE_SECONDS', 1800)),
    'session_absolute' => max(600, (int) $get('SESSION_ABSOLUTE_SECONDS', 28800)),

    'login_max_attempts' => max(1, (int) $get('LOGIN_MAX_ATTEMPTS', 5)),
    'login_window_minutes' => max(1, (int) $get('LOGIN_WINDOW_MINUTES', 15)),

    'password_reset_ttl_minutes' => max(5, (int) $get('PASSWORD_RESET_TTL_MINUTES', 30)),

    'mail_driver' => (string) $get('MAIL_DRIVER', 'log'),
    'mail_from' => (string) $get('MAIL_FROM', 'no-reply@localhost'),

    'max_upload_bytes' => max(1024, (int) $get('MAX_UPLOAD_BYTES', 2 * 1024 * 1024)),

    // Read-only Sepolia anchor settings. Never put a wallet private key here.
    'anchor_rpc_url' => trim((string) $get('ANCHOR_RPC_URL', '')),
    'anchor_contract_address' => strtolower(trim((string) $get('ANCHOR_CONTRACT_ADDRESS', ''))),
    'anchor_chain_id' => (int) $get('ANCHOR_CHAIN_ID', 11155111),
    'anchor_deploy_block' => max(0, (int) $get('ANCHOR_DEPLOY_BLOCK', 0)),
    'anchor_explorer_url' => rtrim((string) $get('ANCHOR_EXPLORER_URL', 'https://sepolia.etherscan.io'), '/'),
];
