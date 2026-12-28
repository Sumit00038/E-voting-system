<?php
declare(strict_types=1);

/** Encryption helpers for stored admin second-factor secrets. */

function mfa_key_from_base64(string $encoded): string
{
    $key = base64_decode(trim($encoded), true);
    if ($key === false || strlen($key) !== 32) {
        throw new RuntimeException('APP_KEY must be 32 random bytes encoded as base64.');
    }
    return $key;
}

function mfa_encrypt_with_key(string $plain, string $key): string
{
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Could not encrypt second-factor secret.');
    }
    return base64_encode($iv . $tag . $cipher);
}

function mfa_decrypt_with_key(string $encoded, string $key): string
{
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 29) {
        throw new RuntimeException('Invalid encrypted second-factor secret.');
    }
    $iv = substr($raw, 0, 12);
    $tag = substr($raw, 12, 16);
    $cipher = substr($raw, 28);
    $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
    if ($plain === false) {
        throw new RuntimeException('Could not decrypt second-factor secret.');
    }
    return $plain;
}
