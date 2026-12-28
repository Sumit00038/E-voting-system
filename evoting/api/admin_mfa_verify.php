<?php
/**
 * Verify an admin second factor (TOTP code or one-time recovery code).
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('../admin_mfa.php');
}
csrf_verify(false);

$pending = admin_mfa_pending_get();
if (!$pending) {
    flash_set('error', 'Sign in again.');
    redirect_to('../index.php');
}

$userId = (int) $pending['user_id'];
$ip = client_ip();
if (
    !rate_limit_allow('admin_mfa:' . $userId, 10, 900)
    || !rate_limit_allow('admin_mfa_ip:' . $ip, 30, 900)
) {
    app_log('mfa', 'Too many second-factor attempts', ['user_id' => $userId]);
    flash_set('error', 'Too many attempts. Please wait a few minutes and try again.');
    redirect_to('../admin_mfa.php');
}

$code = trim((string) ($_POST['code'] ?? ''));
if ($code === '') {
    flash_set('error', 'Enter a code.');
    redirect_to('../admin_mfa.php');
}

$ok = false;
if (preg_match('/^\d{6}$/', $code)) {
    $ok = mfa_verify_totp($userId, $code);
}
if (!$ok) {
    $ok = mfa_verify_recovery($userId, $code);
}

if (!$ok) {
    app_log('mfa', 'Second-factor verification failed', ['user_id' => $userId]);
    flash_set('error', 'Invalid second-factor code.');
    redirect_to('../admin_mfa.php');
}

$stmt = db_query(
    'SELECT id, name, mobile, role, status, auth_version FROM users WHERE id = ? LIMIT 1',
    'i',
    [$userId]
);
$user = $stmt->get_result()->fetch_assoc();
if (
    !$user
    || (int) $user['status'] !== 1
    || (int) $user['auth_version'] !== (int) $pending['auth_version']
    || (int) $user['role'] !== (int) $pending['role']
    || !is_admin_role((int) $user['role'])
) {
    admin_mfa_pending_clear();
    flash_set('error', 'Sign in again.');
    redirect_to('../index.php');
}

admin_mfa_pending_clear();
clear_login_failures((string) $user['mobile'], $ip);
login_user($user, true);

if ((int) $user['role'] === 2) {
    redirect_to('../group/dashboard.php');
}
redirect_to('../voter/dashboard.php');
