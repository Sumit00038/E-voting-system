#!/usr/bin/env php
<?php
declare(strict_types=1);

/**
 * Server-side setup for admin second factor.
 *
 * Usage:
 *   php bin/admin_mfa.php init <mobile>
 *   php bin/admin_mfa.php status <mobile>
 *   php bin/admin_mfa.php reset <mobile>
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

$cmd = $argv[1] ?? '';
$mobile = $argv[2] ?? '';
if (!in_array($cmd, ['init', 'status', 'reset'], true) || $mobile === '') {
    fwrite(STDERR, "Usage: php bin/admin_mfa.php <init|status|reset> <mobile>\n");
    exit(2);
}

$stmt = db_query(
    'SELECT id, name, role, status FROM users WHERE mobile = ? LIMIT 1',
    's',
    [$mobile]
);
$user = $stmt->get_result()->fetch_assoc();
if (!$user) {
    fwrite(STDERR, "User not found.\n");
    exit(2);
}
if ((int) $user['role'] < 2) {
    fwrite(STDERR, "This user is not an admin account.\n");
    exit(2);
}
if ((int) $user['status'] !== 1) {
    fwrite(STDERR, "This account is not approved.\n");
    exit(2);
}
$userId = (int) $user['id'];

if ($cmd === 'status') {
    echo mfa_is_enrolled($userId) ? "Second factor: enrolled\n" : "Second factor: not enrolled\n";
    exit(0);
}

if ($cmd === 'reset') {
    mfa_reset($userId);
    echo "Second factor reset for {$user['name']}. Run init to enroll again.\n";
    exit(0);
}

if (mfa_is_enrolled($userId)) {
    fwrite(STDERR, "Second factor is already enrolled. Run reset first to replace it.\n");
    exit(2);
}

$data = mfa_provision($userId);
echo "Second factor enrolled for {$user['name']}.\n\n";
echo "Add this secret to an authenticator app (6-digit codes, 30 seconds):\n";
echo $data['secret'] . "\n\n";
echo "Recovery codes (each works once; store them offline now):\n";
foreach ($data['recovery_codes'] as $code) {
    echo $code . "\n";
}
echo "\nThese values are shown once and are not written to logs.\n";
