<?php
/**
 * WebAuthn registration — Step 2: verify the attestation with web-auth/webauthn-lib and store the credential.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

use Webauthn\AuthenticatorAttestationResponse;
use Webauthn\AuthenticatorAttestationResponseValidator;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;

$user = require_login(1, true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_error('Method not allowed.', 405);
}
csrf_verify(true);

$input = read_json_body();
$storedOptions = $_SESSION['webauthn_creation_options'] ?? null;
// Options are single use.
unset($_SESSION['webauthn_creation_options']);

if (!is_string($storedOptions) || $storedOptions === '') {
    json_error('Registration session expired. Please try again.', 400);
}

try {
    $serializer = webauthn_serializer();
    /** @var PublicKeyCredentialCreationOptions $options */
    $options = $serializer->deserialize($storedOptions, PublicKeyCredentialCreationOptions::class, 'json');
    /** @var PublicKeyCredential $credential */
    $credential = $serializer->denormalize($input, PublicKeyCredential::class);

    if (!$credential->response instanceof AuthenticatorAttestationResponse) {
        json_error('Invalid registration response.', 400);
    }

    $validator = AuthenticatorAttestationResponseValidator::create(webauthn_factory()->creationCeremony());
    $record = $validator->check($credential->response, $options, webauthn_rp_id());

    // The user handle in the credential must be this user.
    if (!hash_equals((string) $user['id'], $record->userHandle)) {
        json_error('Invalid user handle.', 400);
    }

    $credentialIdB64 = base64url_encode($record->publicKeyCredentialId);
    $existing = wc_find_by_credential_id($credentialIdB64);
    if ($existing) {
        json_error('This fingerprint is already registered.', 409);
    }

    wc_save_new_record((int) $user['id'], $record);
    json_response(['success' => true, 'message' => 'Fingerprint registered successfully!']);
} catch (Throwable $e) {
    app_log('webauthn', 'Registration failed: ' . $e->getMessage(), ['user_id' => $user['id']]);
    json_error('Fingerprint registration failed. Please try again.', 400);
}
