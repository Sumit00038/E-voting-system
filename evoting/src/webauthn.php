<?php
/**
 * WebAuthn (passkey) support using web-auth/webauthn-lib.
 * All cryptographic checks are done by the library. This file only connects it to our database.
 */
declare(strict_types=1);

use Symfony\Component\Serializer\SerializerInterface;
use Webauthn\AttestationStatement\AttestationStatementSupportManager;
use Webauthn\CeremonyStep\CeremonyStepManagerFactory;
use Webauthn\Counter\CounterChecker;
use Webauthn\CredentialRecord;
use Webauthn\Denormalizer\WebauthnSerializerFactory;
use Webauthn\Exception\CounterException;

/**
 * Relying Party ID comes from configuration, never from the Host header.
 */
function webauthn_rp_id(): string
{
    return strtolower(trim((string) config('webauthn_rp_id')));
}

function webauthn_origin(): string
{
    return rtrim((string) config('webauthn_origin'), '/');
}

function webauthn_assert_config(): void
{
    $origin = webauthn_origin();
    $rpId = webauthn_rp_id();
    $parts = parse_url($origin);
    if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host']) || $rpId === '') {
        throw new RuntimeException('WebAuthn origin or RP ID is not configured correctly.');
    }
    $scheme = strtolower((string) $parts['scheme']);
    $host = strtolower((string) $parts['host']);
    if (config('app_env') === 'production' && $scheme !== 'https') {
        throw new RuntimeException('WEBAUTHN_ORIGIN must use HTTPS in production.');
    }
    if ($scheme === 'http' && !in_array($rpId, ['localhost', '127.0.0.1', '[::1]'], true)) {
        throw new RuntimeException('HTTP WebAuthn is allowed only for localhost.');
    }
    if ($host !== $rpId && !str_ends_with($host, '.' . $rpId)) {
        throw new RuntimeException('WEBAUTHN_RP_ID does not match WEBAUTHN_ORIGIN.');
    }
}

function webauthn_serializer(): SerializerInterface
{
    static $serializer = null;
    if ($serializer === null) {
        $asm = AttestationStatementSupportManager::create();
        $serializer = (new WebauthnSerializerFactory($asm))->create();
    }
    return $serializer;
}

/**
 * Some platform authenticators (for example Windows Hello and Apple) always send a
 * sign counter of 0. Allow that case, but require a strict increase otherwise.
 */
final class EvotingCounterChecker implements CounterChecker
{
    public function check(CredentialRecord $credentialRecord, int $currentCounter): void
    {
        $stored = $credentialRecord->counter;
        if ($currentCounter === 0 && $stored === 0) {
            return;
        }
        if ($currentCounter <= $stored) {
            throw CounterException::create($currentCounter, $stored, 'Invalid counter.');
        }
    }
}

function webauthn_factory(): CeremonyStepManagerFactory
{
    webauthn_assert_config();
    $factory = new CeremonyStepManagerFactory();
    $factory->setCounterChecker(new EvotingCounterChecker());
    $factory->setAllowedOrigins([webauthn_origin()]);
    if (is_local_http()) {
        // Allow http://localhost for local development only. Production requires HTTPS.
        $factory->setSecuredRelyingPartyId([webauthn_rp_id()]);
    }
    return $factory;
}

function base64url_encode(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

// ─── Credential storage ────────────────────────
function wc_serialize(CredentialRecord $record): string
{
    return webauthn_serializer()->serialize($record, 'json');
}

function wc_deserialize(string $json): CredentialRecord
{
    /** @var CredentialRecord $record */
    $record = webauthn_serializer()->deserialize($json, CredentialRecord::class, 'json');
    return $record;
}

/** @return array<int, array<string, mixed>> Active credential rows for a user. */
function wc_user_active_rows(int $userId): array
{
    $stmt = db_query(
        'SELECT id, user_id, credential_id, data, label, created_at
         FROM webauthn_credentials
         WHERE user_id = ? AND revoked_at IS NULL
         ORDER BY id ASC',
        'i',
        [$userId]
    );
    $rows = [];
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $rows[] = $r;
    }
    return $rows;
}

function wc_find_by_credential_id(string $credentialIdB64): ?array
{
    $stmt = db_query(
        'SELECT id, user_id, credential_id, data, label, created_at
         FROM webauthn_credentials
         WHERE credential_id = ? AND revoked_at IS NULL LIMIT 1',
        's',
        [$credentialIdB64]
    );
    $row = $stmt->get_result()->fetch_assoc();
    return $row ?: null;
}

function wc_save_new_record(int $userId, CredentialRecord $record): void
{
    $stmt = db_query(
        'INSERT INTO webauthn_credentials (user_id, credential_id, data) VALUES (?, ?, ?)',
        'iss',
        [$userId, base64url_encode($record->publicKeyCredentialId), wc_serialize($record)]
    );
    if ($stmt->affected_rows !== 1) {
        throw new RuntimeException('Could not save credential.');
    }
}

function wc_update_record(CredentialRecord $record): void
{
    db_query(
        'UPDATE webauthn_credentials SET data = ?, last_used_at = NOW()
         WHERE credential_id = ? AND revoked_at IS NULL',
        'ss',
        [wc_serialize($record), base64url_encode($record->publicKeyCredentialId)]
    );
}

function wc_revoke_all_for_user(int $userId): void
{
    db_query(
        'UPDATE webauthn_credentials SET revoked_at = NOW() WHERE user_id = ? AND revoked_at IS NULL',
        'i',
        [$userId]
    );
}

function wc_count_active(int $userId): int
{
    $stmt = db_query(
        'SELECT COUNT(*) AS c FROM webauthn_credentials WHERE user_id = ? AND revoked_at IS NULL',
        'i',
        [$userId]
    );
    return (int) ($stmt->get_result()->fetch_assoc()['c'] ?? 0);
}
