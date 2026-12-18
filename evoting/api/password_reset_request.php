<?php
/**
 * Password reset request: stores a single-use hashed token and sends the link by email.
 * The response is always the same, so it does not reveal which emails are registered.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    redirect_to('../forgot_password.php');
}
csrf_verify(false);

$done = static function (): never {
    flash_set('success', 'If that email address is registered, a reset link has been sent. Check your inbox.');
    redirect_to('../forgot_password.php');
};

$email = strtolower(trim((string) ($_POST['email'] ?? '')));
$ip = client_ip();

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $done();
}
if (!rate_limit_allow('reset_ip:' . $ip, 5, 3600) || !rate_limit_allow('reset_email:' . $email, 3, 3600)) {
    flash_set('error', 'Too many reset requests. Please wait and try again later.');
    redirect_to('../forgot_password.php');
}

$stmt = db_query('SELECT id, name, email, status FROM users WHERE email = ? LIMIT 1', 's', [$email]);
$user = $stmt->get_result()->fetch_assoc();

if ($user && (int) $user['status'] !== 2 && !empty($user['email'])) {
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    $expiresAt = date('Y-m-d H:i:s', time() + ((int) config('password_reset_ttl_minutes')) * 60);
    $link = config('app_url') . '/reset_password.php?token=' . $token;
    $ttl = (int) config('password_reset_ttl_minutes');

    $db = db();
    $db->begin_transaction();
    try {
        db_query('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL', 'i', [(int) $user['id']]);
        db_query(
            'INSERT INTO password_resets (user_id, token_hash, expires_at, requested_ip) VALUES (?, ?, ?, ?)',
            'isss',
            [(int) $user['id'], $hash, $expiresAt, $ip]
        );
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        app_log('password_reset', 'Could not store token: ' . $e->getMessage());
        $done();
    }

    $body = "Hello {$user['name']},\n\n"
        . "We received a request to reset your E-Voting password.\n"
        . "Open this link within {$ttl} minutes to choose a new password:\n\n"
        . "{$link}\n\n"
        . "If you did not request this, you can ignore this email. Your password will not change.\n";
    send_mail((string) $user['email'], 'E-Voting password reset', $body);
}

$done();
