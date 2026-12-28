<?php
declare(strict_types=1);

require_once __DIR__ . '/totp.php';
require_once __DIR__ . '/mfa_crypto.php';

/** Second factor for group and system admin roles (role 2 and above). */

function mfa_app_key(): string
{
    return mfa_key_from_base64((string) config('app_key'));
}

function mfa_encrypt(string $plain): string
{
    return mfa_encrypt_with_key($plain, mfa_app_key());
}

function mfa_decrypt(string $encoded): string
{
    return mfa_decrypt_with_key($encoded, mfa_app_key());
}

function mfa_row(int $userId): ?array
{
    $stmt = db_query(
        'SELECT user_id, secret_enc, enabled_at, last_totp_step FROM admin_mfa WHERE user_id = ? LIMIT 1',
        'i',
        [$userId]
    );
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function mfa_is_enrolled(int $userId): bool
{
    return mfa_row($userId) !== null;
}

/** Create a new secret and recovery codes. Old data is replaced. */
function mfa_provision(int $userId): array
{
    $secret = totp_generate_secret();
    $codes = mfa_generate_recovery_codes();
    $db = db();
    $db->begin_transaction();
    try {
        db_query('DELETE FROM admin_recovery_codes WHERE user_id = ?', 'i', [$userId]);
        db_query('DELETE FROM admin_mfa WHERE user_id = ?', 'i', [$userId]);
        db_query(
            'INSERT INTO admin_mfa (user_id, secret_enc) VALUES (?, ?)',
            'is',
            [$userId, mfa_encrypt($secret)]
        );
        foreach ($codes as $code) {
            db_query(
                'INSERT INTO admin_recovery_codes (user_id, code_hash) VALUES (?, ?)',
                'is',
                [$userId, password_hash(mfa_normalize_code($code), PASSWORD_DEFAULT)]
            );
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
    return ['secret' => $secret, 'recovery_codes' => $codes];
}

function mfa_reset(int $userId): void
{
    $db = db();
    $db->begin_transaction();
    try {
        db_query('DELETE FROM admin_recovery_codes WHERE user_id = ?', 'i', [$userId]);
        db_query('DELETE FROM admin_mfa WHERE user_id = ?', 'i', [$userId]);
        $db->commit();
    } catch (Throwable $e) {
        $db->rollback();
        throw $e;
    }
}

function mfa_verify_totp(int $userId, string $code): bool
{
    $row = mfa_row($userId);
    if (!$row) {
        return false;
    }
    try {
        $secret = mfa_decrypt((string) $row['secret_enc']);
    } catch (Throwable $e) {
        app_log('mfa', 'Could not decrypt second-factor secret', ['user_id' => $userId]);
        return false;
    }
    $step = totp_verify($secret, $code);
    if ($step === null) {
        return false;
    }
    $stmt = db_query(
        'UPDATE admin_mfa SET last_totp_step = ?
         WHERE user_id = ? AND (last_totp_step IS NULL OR last_totp_step < ?)',
        'iii',
        [$step, $userId, $step]
    );
    return $stmt->affected_rows === 1;
}

function mfa_verify_recovery(int $userId, string $code): bool
{
    $normalized = mfa_normalize_code($code);
    if (strlen($normalized) < 8) {
        return false;
    }
    $stmt = db_query(
        'SELECT id, code_hash FROM admin_recovery_codes WHERE user_id = ? AND used_at IS NULL',
        'i',
        [$userId]
    );
    $res = $stmt->get_result();
    $matchId = null;
    while ($row = $res->fetch_assoc()) {
        if (password_verify($normalized, (string) $row['code_hash'])) {
            $matchId = (int) $row['id'];
            break;
        }
    }
    if ($matchId === null) {
        return false;
    }
    $upd = db_query(
        'UPDATE admin_recovery_codes SET used_at = NOW() WHERE id = ? AND used_at IS NULL',
        'i',
        [$matchId]
    );
    return $upd->affected_rows === 1;
}
