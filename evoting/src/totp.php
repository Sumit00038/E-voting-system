<?php
declare(strict_types=1);

/**
 * Small RFC 6238 TOTP helpers (SHA-1, 30-second steps, 6 digits) and recovery-code helpers.
 * No secrets are stored here.
 */

function base32_encode(string $bytes): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
        $bits .= str_pad(decbin(ord($bytes[$i])), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $chunk) {
        $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
        $out .= $alphabet[bindec($chunk)];
    }
    return $out;
}

function base32_decode(string $secret): string
{
    $secret = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $secret) ?? '');
    if ($secret === '') {
        return '';
    }
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    for ($i = 0, $n = strlen($secret); $i < $n; $i++) {
        $pos = strpos($alphabet, $secret[$i]);
        if ($pos === false) {
            return '';
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $chunk) {
        if (strlen($chunk) === 8) {
            $out .= chr(bindec($chunk));
        }
    }
    return $out;
}

function totp_generate_secret(int $bytes = 20): string
{
    return base32_encode(random_bytes($bytes));
}

function totp_code(string $secret, int $step, int $digits = 6): string
{
    $key = base32_decode($secret);
    if ($key === '') {
        throw new RuntimeException('Invalid second-factor secret.');
    }
    $counter = pack('N', ($step >> 32) & 0xFFFFFFFF) . pack('N', $step & 0xFFFFFFFF);
    $hash = hash_hmac('sha1', $counter, $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $binary = ((ord($hash[$offset]) & 0x7F) << 24)
        | ((ord($hash[$offset + 1]) & 0xFF) << 16)
        | ((ord($hash[$offset + 2]) & 0xFF) << 8)
        | (ord($hash[$offset + 3]) & 0xFF);
    $mod = 10 ** $digits;
    return str_pad((string) ($binary % $mod), $digits, '0', STR_PAD_LEFT);
}

/** Return the matched time step, or null when the code is not valid within +/- one step. */
function totp_verify(string $secret, string $code, ?int $now = null): ?int
{
    $code = preg_replace('/\s+/', '', $code) ?? '';
    if (!preg_match('/^\d{6}$/', $code)) {
        return null;
    }
    $now ??= time();
    $step = intdiv($now, 30);
    try {
        for ($i = -1; $i <= 1; $i++) {
            $candidate = $step + $i;
            if (hash_equals(totp_code($secret, $candidate), $code)) {
                return $candidate;
            }
        }
    } catch (Throwable $e) {
        return null;
    }
    return null;
}

/** @return string[] Recovery codes in grouped form, for example ABCD-EFGH-IJKL. */
function mfa_generate_recovery_codes(int $count = 8): array
{
    $codes = [];
    for ($i = 0; $i < $count; $i++) {
        $raw = strtoupper(bin2hex(random_bytes(6)));
        $codes[] = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 4);
    }
    return $codes;
}

function mfa_normalize_code(string $code): string
{
    return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
}
