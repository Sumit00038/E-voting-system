<?php
/**
 * Revoke all registered fingerprints for the logged-in voter.
 * Requires POST, CSRF token and the account password.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

$user = require_login(1, true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_error('Method not allowed.', 405);
}
csrf_verify(true);

$userId = (int) $user['id'];
if (!rate_limit_allow('webauthn_revoke:' . $userId, 10, 3600)) {
    json_error('Too many attempts. Please try again later.', 429);
}

$input = read_json_body();
$password = (string) ($input['password'] ?? '');
$pwStmt = db_query('SELECT password FROM users WHERE id = ? LIMIT 1', 'i', [$userId]);
$pwRow = $pwStmt->get_result()->fetch_assoc();
if ($password === '' || !$pwRow || !password_verify($password, (string) $pwRow['password'])) {
    json_error('Password is incorrect.', 403);
}

wc_revoke_all_for_user($userId);
app_log('webauthn', 'Fingerprint credentials revoked by user', ['user_id' => $userId]);
json_response(['success' => true, 'message' => 'Fingerprint removed.']);
