<?php
/**
 * Login: POST only, CSRF protected, rate limited, regenerates the session ID.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('../index.php');
}
csrf_verify(false);

$mobile = trim((string) ($_POST['mobile'] ?? ''));
$password = (string) ($_POST['password'] ?? '');
$role = (int) ($_POST['role'] ?? 1);
$ip = client_ip();

if ($mobile === '' || $password === '') {
    flash_set('error', 'All fields are required.');
    redirect_to('../index.php');
}

if (login_failure_count($mobile, $ip) >= (int) config('login_max_attempts')) {
    flash_set('error', 'Too many failed attempts. Please wait a few minutes and try again.');
    redirect_to('../index.php');
}

$invalid = false;
if (!preg_match('/^[0-9]{10}$/', $mobile) || !in_array($role, [1, 2], true)) {
    $invalid = true;
} else {
    $stmt = db_query(
        'SELECT id, name, mobile, password, role, status, auth_version FROM users WHERE mobile = ? LIMIT 1',
        's',
        [$mobile]
    );
    $user = $stmt->get_result()->fetch_assoc();
    if (!$user || !password_verify($password, (string) $user['password']) || (int) $user['role'] !== $role) {
        $invalid = true;
    }
}

if ($invalid) {
    record_login_failure($mobile, $ip);
    flash_set('error', 'Invalid mobile number or password.');
    redirect_to('../index.php');
}

if ((int) $user['status'] === 0) {
    flash_set('error', 'Your account is waiting for approval. You can sign in after an admin approves it.');
    redirect_to('../index.php');
}
if ((int) $user['status'] === 2) {
    flash_set('error', 'Your account was rejected. Contact the administrator.');
    redirect_to('../index.php');
}

// Upgrade the password hash if the default algorithm changed.
if (password_needs_rehash((string) $user['password'], PASSWORD_DEFAULT)) {
    db_query(
        'UPDATE users SET password = ? WHERE id = ?',
        'si',
        [password_hash($password, PASSWORD_DEFAULT), (int) $user['id']]
    );
}

clear_login_failures($mobile, $ip);

if (is_admin_role((int) $user['role'])) {
    if (!mfa_is_enrolled((int) $user['id'])) {
        flash_set('error', 'Admin accounts need second-factor setup. Ask the server administrator to run bin/admin_mfa.php init.');
        redirect_to('../index.php');
    }
    admin_mfa_pending_set($user);
    redirect_to('../admin_mfa.php');
}

login_user($user);

if ((int) $user['role'] === 2) {
    redirect_to('../group/dashboard.php');
}
redirect_to('../voter/dashboard.php');
