<?php
/**
 * Password reset confirm: validates the single-use token, sets the new password,
 * and invalidates all existing sessions by bumping users.auth_version.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('../forgot_password.php');
}
csrf_verify(false);

$token = (string) ($_POST['token'] ?? '');
$password = (string) ($_POST['password'] ?? '');
$cpassword = (string) ($_POST['cpassword'] ?? '');
$tokenUrl = '../reset_password.php?token=' . urlencode($token);

$fail = static function (string $message) use ($tokenUrl): never {
    flash_set('error', $message);
    redirect_to($tokenUrl);
};

if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
    $fail('This reset link is invalid. Please request a new one.');
}
if (strlen($password) < 8) {
    $fail('Password must be at least 8 characters.');
}
if (strlen($password) > 72) {
    $fail('Password must be 72 characters or fewer.');
}
if ($password !== $cpassword) {
    $fail('Password and confirm password do not match.');
}

$hash = hash('sha256', $token);
$stmt = db_query(
    'SELECT id, user_id, expires_at, used_at FROM password_resets
     WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1',
    's',
    [$hash]
);
$reset = $stmt->get_result()->fetch_assoc();
if (!$reset) {
    $fail('This reset link is invalid or has expired. Please request a new one.');
}

$db = db();
$db->begin_transaction();
try {
    db_query(
        'UPDATE users SET password = ?, auth_version = auth_version + 1 WHERE id = ?',
        'si',
        [password_hash($password, PASSWORD_DEFAULT), (int) $reset['user_id']]
    );
    db_query('UPDATE password_resets SET used_at = NOW() WHERE id = ?', 'i', [(int) $reset['id']]);
    db_query('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', 'i', [(int) $reset['user_id']]);
    $db->commit();
} catch (Throwable $e) {
    $db->rollback();
    app_log('password_reset', 'Confirm failed: ' . $e->getMessage());
    $fail('Password reset failed. Please try again.');
}

flash_set('success', 'Your password has been changed. You can sign in with your new password.');
redirect_to('../index.php');
