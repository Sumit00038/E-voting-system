<?php
/**
 * WebAuthn registration — Step 1: create credential creation options.
 * POST only, CSRF protected. Replacing an existing fingerprint requires the account password.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialDescriptor;
use Webauthn\PublicKeyCredentialParameters;
use Webauthn\PublicKeyCredentialRpEntity;
use Webauthn\PublicKeyCredentialUserEntity;

$user = require_login(1, true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_error('Method not allowed.', 405);
}
csrf_verify(true);

if (!rate_limit_allow('webauthn_reg:' . $user['id'], 20, 3600)) {
    json_error('Too many attempts. Please try again later.', 429);
}

$userId = (int) $user['id'];
$existingRows = wc_user_active_rows($userId);

// Replacing an existing fingerprint needs the password (protects against a stolen session).
if ($existingRows) {
    $input = json_decode((string) file_get_contents('php://input'), true);
    $password = is_array($input) ? (string) ($input['password'] ?? '') : '';
    $pwStmt = db_query('SELECT password FROM users WHERE id = ? LIMIT 1', 'i', [$userId]);
    $pwRow = $pwStmt->get_result()->fetch_assoc();
    if ($password === '' || !$pwRow || !password_verify($password, (string) $pwRow['password'])) {
        json_error('Enter your account password to replace your fingerprint.', 403);
    }
}

$rpId = webauthn_rp_id();
$rpEntity = PublicKeyCredentialRpEntity::create('E-Voting System', $rpId);
$userEntity = PublicKeyCredentialUserEntity::create(
    (string) $user['mobile'],
    (string) $userId,
    (string) $user['name']
);

$excludeCredentials = [];
foreach ($existingRows as $row) {
    try {
        $record = wc_deserialize((string) $row['data']);
        $excludeCredentials[] = PublicKeyCredentialDescriptor::create(
            PublicKeyCredentialDescriptor::CREDENTIAL_TYPE_PUBLIC_KEY,
            $record->publicKeyCredentialId,
            $record->transports
        );
    } catch (Throwable $e) {
        app_log('webauthn', 'Could not read stored credential: ' . $e->getMessage());
    }
}

$options = PublicKeyCredentialCreationOptions::create(
    $rpEntity,
    $userEntity,
    random_bytes(32),
    [
        PublicKeyCredentialParameters::createPk(-7),   // ES256
        PublicKeyCredentialParameters::createPk(-257), // RS256
    ],
    AuthenticatorSelectionCriteria::create(
        AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_PLATFORM,
        AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_REQUIRED,
        AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_PREFERRED
    ),
    PublicKeyCredentialCreationOptions::ATTESTATION_CONVEYANCE_PREFERENCE_NONE,
    $excludeCredentials,
    60000
);

$json = webauthn_serializer()->serialize($options, 'json');
$_SESSION['webauthn_creation_options'] = $json;

header('Content-Type: application/json; charset=utf-8');
echo $json;
